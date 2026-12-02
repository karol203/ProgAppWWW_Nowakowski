<?php
$adminLogin = 'admin';
$adminPassHash = '$2y$10$L2AoCpzTzcz8RUKP89RT4./AkjwTocggukMqzpI.6EGCmNQ1xN.Ha';

$dbHost = '127.0.0.1';
$dbPort = 3306;
$dbName = 'moja_strona';
$dbUser = 'cms_admin';
$dbPass = 'AdminHaslo123!';
$dbCharset = 'utf8mb4';

$dsn = "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=$dbCharset";
$opcjePdo = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
];

$pdoAdmin = new PDO($dsn, $dbUser, $dbPass, $opcjePdo);