<?php
declare(strict_types=1);

$dbAuthHost = '127.0.0.1';
$dbAuthName = 'moja_strona_lab8';
$dbAuthUser = 'cms_auth';
$dbAuthPass = 'WSTAW_HASLO_CMS_AUTH';
$dbAuthCharset = 'utf8mb4';

$dsnAuth = "mysql:host={$dbAuthHost};dbname={$dbAuthName};charset={$dbAuthCharset}";

try {
    $pdoAuth = new PDO($dsnAuth, $dbAuthUser, $dbAuthPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log('Błąd połączenia PDO (auth): ' . $e->getMessage());
    http_response_code(500);
    exit('Błąd połączenia z usługą uwierzytelniania.');
}