<?php
if (!defined('FLUX_ROOT')) exit;

// Who may open each page: the player page asks to log in, the webhook takes Cripay's signed requests, and the
// settings are for admins.
return array(
	'modules' => array(
		'cripay' => array(
			'index'  => AccountLevel::ANYONE,
			'notify' => AccountLevel::ANYONE,
			'admin'  => AccountLevel::ADMIN,
		),
	),
);
