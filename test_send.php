<?php
require_once __DIR__ . '/lib/notify.php';
$res = send_whatsapp('6282248139051', 'Tes WA dari server pada ' . date('c'));
var_export($res);