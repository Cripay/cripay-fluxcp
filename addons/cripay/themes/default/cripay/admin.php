<?php if (!defined('FLUX_ROOT')) exit; ?>
<h2>Cripay</h2>
<?php if ($cripayError !== ''): ?>
	<p class="red"><?php echo cripay_fluxcp_html($cripayError) ?></p>
<?php endif ?>
<?php if ($cripaySaved !== ''): ?>
	<p class="green"><?php echo cripay_fluxcp_html($cripaySaved) ?></p>
<?php endif ?>
<?php if ($cripay): ?>
	<table class="vertical-table">
		<tr><th>Webhook URL</th><td><code id="cripay-webhook-url" style="overflow-wrap:anywhere"><?php echo cripay_fluxcp_html($cripayWebhookUrl) ?></code><br />Add it in the Cripay console → Developers → Webhooks.</td></tr>
		<tr><th>Player page</th><td><code style="overflow-wrap:anywhere"><?php echo cripay_fluxcp_html($cripayPlayerUrl) ?></code><br />Listed under Donations as "Pay with Crypto".</td></tr>
		<tr><th>Server group</th><td><?php echo cripay_fluxcp_html($cripay['server']) ?>: Cripay adds credits to accounts of this group, the first one in config/servers.php.</td></tr>
		<tr><th>Mode</th><td><?php echo cripay_fluxcp_html($cripaySettings['mode'] ? $cripaySettings['mode'] : 'none') ?>. Site: <?php echo cripay_fluxcp_html($cripay['site']) ?>.</td></tr>
		<tr><th>Status</th><td>
			<?php if ($cripayProblems): ?>
				<ul id="cripay-problems">
				<?php foreach ($cripayProblems as $cripayProblem): ?>
					<li><?php echo cripay_fluxcp_html($cripayProblem) ?></li>
				<?php endforeach ?>
				</ul>
			<?php else: ?>
				<span id="cripay-ready" class="green">Ready: logged-in players can pay with crypto on the player page.</span>
			<?php endif ?>
		</td></tr>
		<?php if ($cripayAdvice !== ''): ?>
			<tr><th>Credits table</th><td id="cripay-engine"><?php echo cripay_fluxcp_html($cripayAdvice) ?></td></tr>
		<?php endif ?>
	</table>

	<h3>Settings</h3>
	<form action="<?php echo cripay_fluxcp_html($this->url) ?>" method="post" id="cripay-settings">
		<?php echo $this->moduleActionFormInputs('cripay', 'admin') ?>
		<table class="generic-form-table">
			<tr>
				<th><label>Status</label></th>
				<td>
					<label><input type="radio" name="enabled" value="1"<?php echo $cripaySettings['enabled'] ? ' checked' : '' ?> /> On</label>
					<label><input type="radio" name="enabled" value="0"<?php echo $cripaySettings['enabled'] ? '' : ' checked' ?> /> Off</label>
					<p>Turns the player page on.</p>
				</td>
			</tr>
			<?php foreach ($cripayFields as $cripayField): ?>
				<tr>
					<th><label for="cripay-<?php echo $cripayField[0] ?>"><?php echo cripay_fluxcp_html($cripayField[1]) ?></label></th>
					<td>
						<?php if ($cripayField[3] === 'textarea'): ?>
							<textarea id="cripay-<?php echo $cripayField[0] ?>" name="<?php echo $cripayField[0] ?>" rows="5" cols="40"><?php echo cripay_fluxcp_html($cripayValue($cripayField[0])) ?></textarea>
						<?php elseif ($cripayField[3] === 'password'): ?>
							<input id="cripay-<?php echo $cripayField[0] ?>" type="password" name="<?php echo $cripayField[0] ?>" autocomplete="off" value="" size="40" placeholder="<?php echo $cripayValue($cripayField[0]) !== '' ? 'Saved. Leave empty to keep it.' : '' ?>" />
						<?php else: ?>
							<input id="cripay-<?php echo $cripayField[0] ?>" type="<?php echo $cripayField[3] ?>" name="<?php echo $cripayField[0] ?>" value="<?php echo cripay_fluxcp_html($cripayValue($cripayField[0])) ?>" size="40" />
						<?php endif ?>
						<p><?php echo cripay_fluxcp_html($cripayField[2]) ?></p>
					</td>
				</tr>
			<?php endforeach ?>
			<tr>
				<td colspan="2">
					<input type="hidden" name="cripay_token" value="<?php echo cripay_fluxcp_html(cripay_fluxcp_token()) ?>" />
					<button type="submit" name="cripay_save" value="1">Save Settings</button>
				</td>
			</tr>
		</table>
	</form>

	<h3>Orders</h3>
	<?php if ($cripayOrders): ?>
		<table class="horizontal-table" id="cripay-admin-orders" style="table-layout:fixed;width:100%">
			<colgroup><col style="width:6%" /><col style="width:12%" /><col style="width:8%" /><col style="width:10%" /><col style="width:7%" /><col style="width:14%" /><col style="width:31%" /><col style="width:12%" /></colgroup>
			<thead><tr><th>Order</th><th>Account</th><th>Credits</th><th>Price</th><th>Status</th><th>Cripay payment</th><th>Note</th><th>Updated</th></tr></thead>
			<tbody>
			<?php foreach ($cripayOrders as $cripayRow): ?>
				<tr>
					<td><?php echo (int) $cripayRow['id'] ?></td>
					<td style="overflow-wrap:anywhere"><?php echo cripay_fluxcp_html($cripayRow['userid']) ?> (<?php echo (int) $cripayRow['account_id'] ?>)</td>
					<td><?php echo (int) $cripayRow['credits'] ?></td>
					<td><?php echo cripay_fluxcp_html($cripayRow['amount'] . ' ' . $cripayRow['currency']) ?></td>
					<td><?php echo cripay_fluxcp_html($cripayRow['status']) ?></td>
					<td style="overflow-wrap:anywhere"><?php echo cripay_fluxcp_html($cripayRow['payment_id']) ?></td>
					<td style="overflow-wrap:anywhere"><?php echo cripay_fluxcp_html($cripayRow['note']) ?></td>
					<td><?php echo gmdate('Y-m-d H:i', $cripayRow['updated_at']) ?> UTC</td>
				</tr>
			<?php endforeach ?>
			</tbody>
		</table>
	<?php else: ?>
		<p>No orders yet.</p>
	<?php endif ?>
<?php endif ?>
