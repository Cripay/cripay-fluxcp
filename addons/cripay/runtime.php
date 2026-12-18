<?php

/**
 * The add-on inside a running FluxCP: its connection to the login database, its settings, this site's address and its
 * log. Included by the add-on's pages (modules/cripay/*.php), which FluxCP runs after it has loaded its config.
 *
 * @license MIT
 */

if (!defined('FLUX_ROOT')) exit;

require_once __DIR__ . '/bootstrap.php';

if (!function_exists('cripay_fluxcp')) {
    /**
     * The add-on's settings and tables, and this installation's site.
     *
     * Cripay credits accounts of FluxCP's first server group (the first entry of config/servers.php). The connection
     * uses that group's DbConfig, to its login database, where rAthena keeps `login` and FluxCP keeps cp_credits and
     * cp_txnlog, so adding credits is one transaction on one connection.
     *
     * @return array{settings: array, saved: array, store: \Cripay\FluxCP\Store, site: string, server: string}
     */
    function cripay_fluxcp(): array
    {
        static $cripay = null;
        if ($cripay !== null) {
            return $cripay;
        }
        $groups = Flux::$loginAthenaGroupRegistry;
        if (!$groups) {
            throw new RuntimeException('FluxCP has no server group.');
        }
        $server = (string) key($groups);
        $config = current($groups)->connection->dbConfig;
        $dsn = 'mysql:';
        if ($config->getSocket()) {
            $dsn .= 'unix_socket=' . $config->getSocket();
        } else {
            $dsn .= 'host=' . $config->getHostname();
            if ($config->getPort()) {
                $dsn .= ';port=' . $config->getPort();
            }
        }
        $dsn .= ';dbname=' . $config->getDatabase() . ';charset=utf8mb4';
        $db = new PDO($dsn, (string) $config->getUsername(), (string) $config->getPassword(), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        $store = new \Cripay\FluxCP\Store($db, [
            'credits' => Flux::config('FluxTables.CreditsTable'),
            'transactions' => Flux::config('FluxTables.TransactionTable'),
        ]);
        if (!$store->installed()) {
            $store->install();
        }
        $saved = $store->settings();
        $cripay = [
            'settings' => \Cripay\FluxCP\Config::read(static function (string $field) use ($saved) {
                return $saved[$field] ?? null;
            }),
            'saved' => $saved,
            'store' => $store,
            'site' => \Cripay\FluxCP\Config::site((string) Flux::config('ServerAddress'), (string) Flux::config('BaseURI')),
            'server' => $server,
        ];

        return $cripay;
    }

    /** Reloads the settings after the admin page saved them. */
    function cripay_fluxcp_reload(array $cripay): array
    {
        $saved = $cripay['store']->settings();
        $cripay['saved'] = $saved;
        $cripay['settings'] = \Cripay\FluxCP\Config::read(static function (string $field) use ($saved) {
            return $saved[$field] ?? null;
        });

        return $cripay;
    }

    /** Writes a line to FluxCP's data/logs/cripay.php (a log file PHP refuses to serve, as FluxCP writes its own). */
    function cripay_fluxcp_log(string $line): void
    {
        try {
            require_once 'Flux/LogFile.php';
            $file = new Flux_LogFile(FLUX_DATA_DIR . '/logs/cripay');
            $file->puts('%s', str_replace(["\r", "\n"], ' ', $line));
        } catch (\Throwable $e) {
            error_log($line);
        }
    }

    /** Escapes a value for HTML. */
    function cripay_fluxcp_html($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** The form token of this session, for the add-on's forms (FluxCP's own forms have none). */
    function cripay_fluxcp_token(): string
    {
        if (empty($_SESSION['cripay_token']) || !is_string($_SESSION['cripay_token'])) {
            $_SESSION['cripay_token'] = bin2hex(random_bytes(16));
        }

        return $_SESSION['cripay_token'];
    }

    /** True when a posted form carries this session's token. */
    function cripay_fluxcp_token_ok(): bool
    {
        $posted = $_POST['cripay_token'] ?? '';

        return is_string($posted) && !empty($_SESSION['cripay_token']) && hash_equals((string) $_SESSION['cripay_token'], $posted);
    }
}
