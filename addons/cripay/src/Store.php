<?php

/**
 * The add-on's tables (one row per credits order, one per credited payment, one per handled event, and the settings),
 * kept in the login database of FluxCP's first server group, and the FluxCP and rAthena tables it reads and writes
 * there: `login` (the accounts), FluxCP's credits balance (cp_credits) and its donation log (cp_txnlog).
 *
 * Credits are what make a payment add credits once. The row is keyed by the Cripay payment id and written in the same
 * transaction that marks the order paid, logs the donation and adds the credits, so a redelivered or concurrent webhook
 * for the same payment finds the row (or waits for it) and adds nothing.
 *
 * FluxCP creates cp_credits and cp_txnlog as MyISAM tables, which a rollback cannot undo. So the add-on's own tables
 * are InnoDB, every check runs before those two writes, and the balance is the last statement before COMMIT. With
 * cp_credits converted to InnoDB the whole step is one transaction (the admin page says how).
 *
 * The SQL runs on MySQL/MariaDB (the rAthena database FluxCP uses) and on SQLite (the unit tests).
 *
 * @license MIT
 */

namespace Cripay\FluxCP;

final class Store
{
    /** The table names this site uses: FluxCP's FluxTables, and rAthena's accounts table. */
    public const NAMES = [
        'accounts' => 'login',
        'credits' => 'cp_credits',
        'transactions' => 'cp_txnlog',
    ];

    /** @var \PDO */
    private $db;

    /** @var array */
    private $names;

    /** @var bool */
    private $sqlite;

    /**
     * @param \PDO  $db    A connection to the login database of FluxCP's first server group.
     * @param array $names NAMES, with this site's FluxTables names.
     */
    public function __construct(\PDO $db, array $names = [])
    {
        $this->db = $db;
        $this->names = array_merge(self::NAMES, array_filter($names, 'is_string'));
        foreach ($this->names as $key => $name) {
            if (!self::isName($name)) {
                throw new \InvalidArgumentException('Not a table name: ' . $key);
            }
        }
        $this->sqlite = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    /** True for a plain table name: letters, digits and underscores. */
    public static function isName($name): bool
    {
        return is_string($name) && preg_match('/^[A-Za-z0-9_]{1,64}$/D', $name) === 1;
    }

    /** The CREATE TABLE statements, for MySQL/MariaDB or SQLite. */
    public function schema(): array
    {
        $id = $this->sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
        $tail = $this->sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4';

        return [
            "CREATE TABLE IF NOT EXISTS `cp_cripay_orders` (
                `id` {$id},
                `account_id` INT NOT NULL,
                `userid` VARCHAR(64) NOT NULL,
                `server` VARCHAR(255) NOT NULL,
                `credits` INT NOT NULL,
                `amount` VARCHAR(32) NOT NULL,
                `currency` VARCHAR(8) NOT NULL,
                `site` VARCHAR(255) NOT NULL,
                `status` VARCHAR(16) NOT NULL DEFAULT 'open',
                `payment_id` VARCHAR(64) NOT NULL DEFAULT '',
                `note` TEXT,
                `created_at` INT NOT NULL,
                `updated_at` INT NOT NULL
            ){$tail}",
            "CREATE TABLE IF NOT EXISTS `cp_cripay_credits` (
                `payment_id` VARCHAR(64) NOT NULL PRIMARY KEY,
                `order_id` INT NOT NULL,
                `account_id` INT NOT NULL,
                `credits` INT NOT NULL,
                `amount` VARCHAR(32) NOT NULL,
                `currency` VARCHAR(8) NOT NULL,
                `mode` VARCHAR(8) NOT NULL,
                `created_at` INT NOT NULL
            ){$tail}",
            "CREATE TABLE IF NOT EXISTS `cp_cripay_events` (
                `event_id` VARCHAR(64) NOT NULL PRIMARY KEY,
                `type` VARCHAR(32) NOT NULL,
                `payment_id` VARCHAR(64) NOT NULL DEFAULT '',
                `order_id` INT NOT NULL DEFAULT 0,
                `decision` VARCHAR(32) NOT NULL,
                `created_at` INT NOT NULL
            ){$tail}",
            "CREATE TABLE IF NOT EXISTS `cp_cripay_settings` (
                `name` VARCHAR(64) NOT NULL PRIMARY KEY,
                `value` TEXT
            ){$tail}",
        ];
    }

    /** Creates the tables when they are missing. */
    public function install(): void
    {
        foreach ($this->schema() as $sql) {
            $this->db->exec($sql);
        }
    }

    /** True when the add-on's tables exist. */
    public function installed(): bool
    {
        try {
            $this->run('SELECT 1 FROM `cp_cripay_settings` WHERE 1 = 0', []);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // --- Settings -----------------------------------------------------------------------------------------------

    /** The saved settings, name => value. */
    public function settings(): array
    {
        $values = [];
        foreach ($this->run('SELECT `name`, `value` FROM `cp_cripay_settings`', [])->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $values[(string) $row['name']] = (string) $row['value'];
        }

        return $values;
    }

    /** Saves settings (name => value), in one transaction. */
    public function saveSettings(array $values): void
    {
        $this->db->beginTransaction();
        try {
            foreach ($values as $name => $value) {
                $exists = $this->run('SELECT 1 FROM `cp_cripay_settings` WHERE `name` = ?', [(string) $name])->fetchColumn();
                if ($exists) {
                    $this->run('UPDATE `cp_cripay_settings` SET `value` = ? WHERE `name` = ?', [(string) $value, (string) $name]);
                } else {
                    $this->run('INSERT INTO `cp_cripay_settings` (`name`, `value`) VALUES (?, ?)', [(string) $name, (string) $value]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // --- FluxCP's and rAthena's tables --------------------------------------------------------------------------

    /** A player account (not a server account), or null: `account_id`, `userid` and `email`. */
    public function account(int $accountId): ?array
    {
        $row = $this->run(
            "SELECT `account_id`, `userid`, `email` FROM `{$this->names['accounts']}` WHERE `account_id` = ? AND `sex` <> 'S'",
            [$accountId]
        )->fetch(\PDO::FETCH_ASSOC);

        return $row ? ['account_id' => (int) $row['account_id'], 'userid' => (string) $row['userid'], 'email' => (string) $row['email']] : null;
    }

    /** An account's credits balance, as FluxCP shows it. */
    public function balance(int $accountId): int
    {
        return (int) $this->run("SELECT `balance` FROM `{$this->names['credits']}` WHERE `account_id` = ?", [$accountId])->fetchColumn();
    }

    /**
     * The storage engine of FluxCP's credits table (MyISAM as FluxCP creates it, InnoDB once converted), or '' when
     * it cannot be read.
     */
    public function creditsEngine(): string
    {
        if ($this->sqlite) {
            return '';
        }
        try {
            return (string) $this->run(
                'SELECT `ENGINE` FROM information_schema.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ?',
                [$this->names['credits']]
            )->fetchColumn();
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** The name of FluxCP's credits table. */
    public function creditsTable(): string
    {
        return $this->names['credits'];
    }

    // --- Orders -------------------------------------------------------------------------------------------------

    /**
     * The order to pay a package with: the account's unpaid order for the same package, opened within the payment
     * window, or a new one. Reusing it lets Cripay hand back the payment already open for it, so pressing the button
     * twice never opens two payments.
     *
     * @param array $account `account_id`, `userid` and `server` (the server group's name).
     * @param array $package `amount` (decimal string), `credits` (int) and `currency`.
     */
    public function orderFor(array $account, array $package, string $site, int $windowMinutes, int $now): array
    {
        $rows = $this->run(
            "SELECT * FROM `cp_cripay_orders` WHERE `account_id` = ? AND `credits` = ? AND `amount` = ? AND `currency` = ? AND `site` = ? AND `status` IN ('open', 'pending') AND `created_at` >= ? ORDER BY `id` DESC LIMIT 1",
            [$account['account_id'], $package['credits'], $package['amount'], $package['currency'], $site, $now - $windowMinutes * 60]
        )->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows) {
            return self::row($rows[0]);
        }
        $this->run(
            "INSERT INTO `cp_cripay_orders` (`account_id`, `userid`, `server`, `credits`, `amount`, `currency`, `site`, `status`, `payment_id`, `note`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, 'open', '', '', ?, ?)",
            [$account['account_id'], substr((string) $account['userid'], 0, 64), substr((string) $account['server'], 0, 255), $package['credits'], $package['amount'], $package['currency'], $site, $now, $now]
        );

        return $this->order((int) $this->db->lastInsertId());
    }

    /** One order, or null. */
    public function order(int $id): ?array
    {
        $row = $this->run('SELECT * FROM `cp_cripay_orders` WHERE `id` = ?', [$id])->fetch(\PDO::FETCH_ASSOC);

        return $row ? self::row($row) : null;
    }

    /** The latest orders, newest first, optionally of one account. */
    public function orders(int $limit, int $accountId = 0): array
    {
        $limit = max(1, min(500, $limit));
        $rows = $accountId > 0
            ? $this->run("SELECT * FROM `cp_cripay_orders` WHERE `account_id` = ? ORDER BY `id` DESC LIMIT {$limit}", [$accountId])
            : $this->run("SELECT * FROM `cp_cripay_orders` ORDER BY `id` DESC LIMIT {$limit}", []);

        return array_map([self::class, 'row'], $rows->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** The credit of a payment, or null when it added no credits. */
    public function credit(string $paymentId): ?array
    {
        $row = $this->run('SELECT * FROM `cp_cripay_credits` WHERE `payment_id` = ?', [$paymentId])->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** True when this event id was handled before. */
    public function seen(string $eventId): bool
    {
        return (bool) $this->run('SELECT 1 FROM `cp_cripay_events` WHERE `event_id` = ?', [$eventId])->fetchColumn();
    }

    /** Remembers a handled event; a second delivery of it changes nothing. */
    public function remember(array $event, int $orderId, string $decision, int $now): void
    {
        $this->insertOnce(
            'INSERT INTO `cp_cripay_events` (`event_id`, `type`, `payment_id`, `order_id`, `decision`, `created_at`) VALUES (?, ?, ?, ?, ?, ?)',
            [substr($event['event_id'], 0, 64), substr($event['type'], 0, 32), substr($event['payment_id'], 0, 64), $orderId, substr($decision, 0, 32), $now]
        );
    }

    /** Links the payment opened for an order to it. */
    public function opened(int $orderId, string $paymentId, int $now): void
    {
        $this->run(
            "UPDATE `cp_cripay_orders` SET `payment_id` = ?, `updated_at` = ? WHERE `id` = ? AND `status` IN ('open', 'pending')",
            [$paymentId, $now, $orderId]
        );
    }

    /**
     * Sets an unpaid order's status (pending or failed) and its note. A paid order never changes back.
     *
     * @param string|null $status Null to change only the note.
     */
    public function mark(int $orderId, ?string $status, string $paymentId, string $note, int $now): void
    {
        if ($status === null) {
            $this->run('UPDATE `cp_cripay_orders` SET `note` = ?, `updated_at` = ? WHERE `id` = ?', [$note, $now, $orderId]);

            return;
        }
        $this->run(
            "UPDATE `cp_cripay_orders` SET `status` = ?, `payment_id` = ?, `note` = ?, `updated_at` = ? WHERE `id` = ? AND `status` <> 'paid'",
            [$status, $paymentId, $note, $now, $orderId]
        );
    }

    /**
     * Adds an order's credits to its account for a payment, once. In one transaction it writes the payment's credit,
     * marks the order paid, checks the account, logs the donation in FluxCP's donation history and adds the credits to
     * the balance, in that order.
     *
     * @param string $email The account's email, for the donation history.
     * @return string `credited`, `duplicate` (this payment already added its credits) or `already_paid` (the order
     *                was paid by another payment; nothing was added).
     */
    public function addCredits(array $order, array $payment, string $email, string $mode, string $note, int $now): string
    {
        $paymentId = (string) $payment['id'];
        $credits = (int) $order['credits'];
        if ($credits < 1) {
            throw new \InvalidArgumentException('An order without credits: ' . $order['id']);
        }
        $this->db->beginTransaction();
        $logged = null;
        try {
            $inserted = $this->insertOnce(
                'INSERT INTO `cp_cripay_credits` (`payment_id`, `order_id`, `account_id`, `credits`, `amount`, `currency`, `mode`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$paymentId, $order['id'], $order['account_id'], $credits, (string) ($payment['amount'] ?? ''), (string) ($payment['currency'] ?? ''), $mode, $now]
            );
            if (!$inserted) {
                $this->db->rollBack();

                return 'duplicate';
            }
            $paid = $this->run(
                "UPDATE `cp_cripay_orders` SET `status` = 'paid', `payment_id` = ?, `note` = ?, `updated_at` = ? WHERE `id` = ? AND `status` <> 'paid'",
                [$paymentId, $note, $now, $order['id']]
            )->rowCount();
            if ($paid !== 1) {
                $this->db->rollBack();

                return 'already_paid';
            }
            if ($this->account((int) $order['account_id']) === null) {
                throw new \RuntimeException(sprintf('account %d was not found', $order['account_id']));
            }

            // FluxCP's donation history (Donations → History) lists this table's completed rows.
            $date = date('Y-m-d H:i:s', $now);
            $this->run(
                "INSERT INTO `{$this->names['transactions']}` (`account_id`, `server_name`, `credits`, `item_name`, `item_number`, `quantity`, `payment_status`, `payment_date`, `mc_gross`, `mc_currency`, `txn_id`, `txn_type`, `payer_email`, `process_date`) VALUES (?, ?, ?, 'Cripay', ?, '1', 'Completed', ?, ?, ?, ?, 'cripay', ?, ?)",
                [$order['account_id'], substr((string) $order['server'], 0, 255), $credits, substr((string) $order['id'], 0, 10), $date, substr((string) $order['amount'], 0, 20), substr((string) $order['currency'], 0, 3), substr('cripay-' . $order['id'], 0, 20), substr($email, 0, 60), $date]
            );
            $logged = (int) $this->db->lastInsertId();

            // Last: the balance. An INSERT … ON DUPLICATE KEY (ON CONFLICT on SQLite) adds in one statement, whether or
            // not the account has a balance row yet.
            $upsert = $this->sqlite
                ? "INSERT INTO `{$this->names['credits']}` (`account_id`, `balance`, `last_donation_date`, `last_donation_amount`) VALUES (?, ?, ?, ?) ON CONFLICT(`account_id`) DO UPDATE SET `balance` = `balance` + ?, `last_donation_date` = ?, `last_donation_amount` = ?"
                : "INSERT INTO `{$this->names['credits']}` (`account_id`, `balance`, `last_donation_date`, `last_donation_amount`) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE `balance` = `balance` + ?, `last_donation_date` = ?, `last_donation_amount` = ?";
            $amount = (float) $order['amount'];
            $this->run($upsert, [$order['account_id'], $credits, $date, $amount, $credits, $date, $amount]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($logged) {
                // A MyISAM log line survives the rollback: take it back, so a retry logs the donation once.
                try {
                    $this->run("DELETE FROM `{$this->names['transactions']}` WHERE `id` = ? AND `txn_type` = 'cripay'", [$logged]);
                } catch (\Throwable $ignored) {
                }
            }
            throw $e;
        }

        return 'credited';
    }

    /** Runs a statement; any database error is thrown, whatever error mode the connection uses. */
    private function run(string $sql, array $params): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new \RuntimeException('Database error: ' . implode(' ', (array) $this->db->errorInfo()));
        }
        if ($statement->execute($params) === false) {
            $error = $statement->errorInfo();
            throw new \PDOException('Database error: ' . implode(' ', (array) $error), 0);
        }

        return $statement;
    }

    /** Runs an INSERT; false when the row's key already exists. */
    private function insertOnce(string $sql, array $params): bool
    {
        try {
            $statement = $this->db->prepare($sql);
            if ($statement === false) {
                throw new \RuntimeException('Database error: ' . implode(' ', (array) $this->db->errorInfo()));
            }
            if ($statement->execute($params)) {
                return true;
            }
            $state = (string) ($statement->errorInfo()[0] ?? '');
        } catch (\PDOException $e) {
            $state = (string) ($e->errorInfo[0] ?? $e->getCode());
        }
        if ($state === '23000') {
            return false;
        }
        throw new \RuntimeException('Database error: SQLSTATE ' . $state);
    }

    /** An order row with typed numbers. */
    private static function row(array $row): array
    {
        foreach (['id', 'account_id', 'credits', 'created_at', 'updated_at'] as $key) {
            $row[$key] = (int) $row[$key];
        }
        $row['note'] = (string) ($row['note'] ?? '');

        return $row;
    }
}
