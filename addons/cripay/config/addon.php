<?php
if (!defined('FLUX_ROOT')) exit;

// Merged into FluxCP's config/application.php: the player page under Donations, and the settings page, which FluxCP
// lists in its admin menu because only admins may open it (config/access.php).
return array(
	'MenuItems' => array(
		'DonationsLabel' => array(
			'CripayMenuLabel'  => array('module' => 'cripay'),
			'CripayAdminLabel' => array('module' => 'cripay', 'action' => 'admin'),
		),
	),
	'SubMenuItems' => array(
		'cripay' => array(
			'index' => 'Pay with Crypto',
			'admin' => 'Cripay Settings',
		),
	),
);
