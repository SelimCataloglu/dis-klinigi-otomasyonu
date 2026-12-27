<?php
/**
 * Oturum Kapatma (logout.php)
 */

require_once __DIR__ . '/config/db.php';

unset($_SESSION['clinic_user']);
session_regenerate_id(true);

header('Location: login.php');
exit;
