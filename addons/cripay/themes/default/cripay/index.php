<?php if (!defined('FLUX_ROOT')) exit; ?>
<h2>Pay with Crypto</h2>
<?php if ($cripayError !== ''): ?>
	<p class="red" id="cripay-error"><?php echo cripay_fluxcp_html($cripayError) ?></p>
<?php endif ?>
<?php if ($cripayNotice !== ''): ?>
	<p class="notice" id="cripay-notice"><?php echo cripay_fluxcp_html($cripayNotice) ?></p>
<?php endif ?>
<?php if ($cripaySettings): ?>
	<?php if ($cripayOrder): ?>
		<p class="<?php echo $cripayOrder['status'] === 'paid' ? 'green' : 'message' ?>" id="cripay-order" data-status="<?php echo cripay_fluxcp_html($cripayOrder['status']) ?>">
			<strong>Order <?php echo (int) $cripayOrder['id'] ?>: <?php echo number_format($cripayOrder['credits']) ?> credits for <?php echo cripay_fluxcp_html($cripayOrder['amount'] . ' ' . $cripayOrder['currency']) ?></strong><br />
			<?php echo cripay_fluxcp_html(isset($cripayStatuses[$cripayOrder['status']]) ? $cripayStatuses[$cripayOrder['status']] : $cripayOrder['status']) ?>
			<?php if (in_array($cripayOrder['status'], array('open', 'pending'), true)): ?>
				<a href="<?php echo cripay_fluxcp_html($cripayOrderUrl($cripayOrder['id'])) ?>">Check again</a>
			<?php endif ?>
		</p>
	<?php endif ?>
	<p>Pick a package. You pay on Cripay's checkout with a crypto wallet or an exchange, and the credits are added to your account when the payment is confirmed. You spend them like donation credits, in the item shop.</p>
	<p>Your balance: <strong id="cripay-balance"><?php echo number_format((int) $session->account->balance) ?></strong> credits.</p>
	<table class="horizontal-table" id="cripay-packages">
		<thead><tr><th>Credits</th><th>Price</th><th></th></tr></thead>
		<tbody>
		<?php foreach ($cripaySettings['packages'] as $cripayIndex => $cripayPackage): ?>
			<tr>
				<td><?php echo number_format($cripayPackage['credits']) ?> credits</td>
				<td><?php echo cripay_fluxcp_html($cripayPackage['amount'] . ' ' . $cripayPackage['currency']) ?></td>
				<td>
					<form method="post" action="<?php echo cripay_fluxcp_html($this->url) ?>" style="margin:0">
						<?php echo $this->moduleActionFormInputs('cripay', 'index') ?>
						<input type="hidden" name="cripay_token" value="<?php echo cripay_fluxcp_html(cripay_fluxcp_token()) ?>" />
						<input type="hidden" name="cripay_package" value="<?php echo (int) $cripayIndex ?>" />
						<button type="submit" class="cripay-pay">Pay with crypto</button>
					</form>
				</td>
			</tr>
		<?php endforeach ?>
		</tbody>
	</table>
	<?php if ($cripayOrders): ?>
		<h3>Your latest crypto orders</h3>
		<table class="horizontal-table" id="cripay-orders">
			<thead><tr><th>Order</th><th>Credits</th><th>Price</th><th>Status</th></tr></thead>
			<tbody>
			<?php foreach ($cripayOrders as $cripayRow): ?>
				<tr>
					<td><a href="<?php echo cripay_fluxcp_html($cripayOrderUrl($cripayRow['id'])) ?>"><?php echo (int) $cripayRow['id'] ?></a></td>
					<td><?php echo number_format($cripayRow['credits']) ?></td>
					<td><?php echo cripay_fluxcp_html($cripayRow['amount'] . ' ' . $cripayRow['currency']) ?></td>
					<td><?php echo cripay_fluxcp_html(ucfirst($cripayRow['status'])) ?></td>
				</tr>
			<?php endforeach ?>
			</tbody>
		</table>
	<?php endif ?>
<?php endif ?>
