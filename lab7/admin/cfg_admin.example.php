<?php
$adminLogin = 'uzupelnij_login';
$adminPassHash = 'uzupelnij_hash_z_password_hash';

$dbHost = '127.0.0.1';
$dbPort = 3306;
$dbName = 'moja_strona';
$dbUser = 'uzupelnij_uzytkownika_admin';
$dbPass = 'uzupelnij_haslo_bazy';
$dbCharset = 'utf8mb4';

$dsn = "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=$dbCharset";
$opcjePdo = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
];

$pdoAdmin = new PDO($dsn, $dbUser, $dbPass, $opcjePdo);