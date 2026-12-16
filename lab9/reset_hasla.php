<?php
declare(strict_types=1);

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps
]);
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/cfg_auth.php';
require_once __DIR__ . '/contact.php';

$httpCode = 200;
$errors = [];
$mode = 'request';
$formToken = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['akcja'] ?? '';

    if ($action === 'ustaw_haslo') {
        $mode = 'new_password';
        $rawToken = $_POST['token'] ?? '';
        $formToken = is_string($rawToken) ? trim($rawToken) : '';

        if (!verifyCsrfToken()) {
            $httpCode = 403;
            $errors[] = 'Nieprawidlowy lub brakujacy token bezpieczenstwa (CSRF).';
        } elseif (!preg_match('/^[a-f0-9]{64}$/', $formToken)) {
            $httpCode = 400;
            $errors[] = 'Link do zmiany hasla jest nieprawidlowy lub wygasl.';
        } else {
            $password1 = $_POST['haslo1'] ?? '';
            $password2 = $_POST['haslo2'] ?? '';

            if (!is_string($password1) || !is_string($password2)) {
                $httpCode = 400;
                $errors[] = 'Nieprawidlowy format hasla.';
            } elseif ($password1 !== $password2) {
                $httpCode = 400;
                $errors[] = 'Podane hasla nie sa identyczne.';
            } elseif (strlen($password1) < 12 || strlen($password1) > 72) {
                $httpCode = 400;
                $errors[] = 'Nowe haslo musi miec od 12 do 72 bajtow.';
            } else {
                $tokenHash = hash('sha256', $formToken);
                $newHash = password_hash($password1, PASSWORD_DEFAULT);

                $stmt = $pdoAuth->prepare(
                    'UPDATE admin_accounts
                     SET password_hash = :new_hash,
                         reset_token_hash = NULL,
                         reset_expires_at = NULL,
                         session_version = session_version + 1
                     WHERE reset_token_hash = :token_hash
                       AND reset_expires_at > UTC_TIMESTAMP()'
                );
                $stmt->execute([
                    ':new_hash' => $newHash,
                    ':token_hash' => $tokenHash
                ]);

                if ($stmt->rowCount() === 1) {
                    unset(
                        $_SESSION['admin_zalogowany'],
                        $_SESSION['admin_id'],
                        $_SESSION['admin_session_version'],
                        $_SESSION['csrf_admin']
                    );
                    $_SESSION['flash_sukces'] = 'Haslo zostalo zmienione. Zaloguj sie nowym haslem.';
                    header('Location: admin/admin.php', true, 303);
                    exit;
                } else {
                    $httpCode = 400;
                    $errors[] = 'Link do zmiany hasla jest nieprawidlowy, zostal juz uzyty lub wygasl.';
                }
            }
        }
    } else {
        $requestResult = PrzypomnijHaslo($pdoAuth);
        if (!empty($requestResult['errors'])) {
            $errors = $requestResult['errors'];
            $httpCode = http_response_code();
            if ($httpCode === 200) {
                $httpCode = 400;
            }
        }
    }
} elseif (isset($_GET['token'])) {
    // Otwarcie linku przez GET tylko sprawdza waznosc tokenu i nie zmienia stanu bazy,
    // dzieki czemu podglad linku przez skanery poczty lub odswiezenie strony nie zuzywa kodu przed wyslaniem POST.
    $mode = 'new_password';
    $rawToken = $_GET['token'];

    if (!is_string($rawToken) || !preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
        $httpCode = 400;
        $errors[] = 'Link do zmiany hasla jest nieprawidlowy lub wygasl.';
    } else {
        $tokenHash = hash('sha256', $rawToken);
        $stmt = $pdoAuth->prepare(
            'SELECT id FROM admin_accounts
             WHERE reset_token_hash = :token_hash
               AND reset_expires_at > UTC_TIMESTAMP()
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);

        if ($stmt->fetch() === false) {
            $httpCode = 400;
            $errors[] = 'Link do zmiany hasla jest nieprawidlowy, zostal juz uzyty lub wygasl.';
        } else {
            $formToken = $rawToken;
        }
    }
}

$csrf = getCsrfToken();
$sent = (isset($_GET['wyslano']) && $_GET['wyslano'] === '1');
http_response_code($httpCode);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset hasla administratora - v1.8</title>
    <link rel="stylesheet" href="css/style.css">
    <script src="js/main.js" defer></script>
</head>
<body>

    <header class="top-bar">
        <div class="top-lewa">
            <h1>Panel administracyjny CMS</h1>
            <p>Procedura odzyskiwania dostepu (wersja <strong>v1.8</strong>)</p>
        </div>
        <div class="top-prawa">
            <button type="button" id="theme-toggle">Tryb jasny</button>
        </div>
    </header>

    <main>
        <section class="karta">
            <h2>Reset hasla administratora</h2>

            <?php if ($sent) { ?>
                <p role="status" style="color: #2ecc71; font-weight: bold;">
                    Jesli podany adres e-mail jest przypisany do konta administratora, wyslalismy na niego jednorazowy link do zmiany hasla (wazny 15 minut).
                </p>
            <?php } ?>

            <?php if (!empty($errors)) { ?>
                <div role="alert" style="color: #ff4444; font-weight: bold;">
                    <ul>
                        <?php foreach ($errors as $error) { ?>
                            <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php } ?>
                    </ul>
                </div>
            <?php } ?>

            <?php if ($mode === 'new_password' && $formToken !== '') { ?>
                <form action="reset_hasla.php" method="post" class="cms-form">
                    <input type="hidden" name="akcja" value="ustaw_haslo">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($formToken, ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="nowe-haslo-1">Nowe haslo (12-72 znaki):</label>
                    <input type="password" id="nowe-haslo-1" name="haslo1" required minlength="12" maxlength="72" autocomplete="new-password">

                    <label for="nowe-haslo-2">Powtorz nowe haslo:</label>
                    <input type="password" id="nowe-haslo-2" name="haslo2" required minlength="12" maxlength="72" autocomplete="new-password">

                    <button type="submit">Ustaw nowe haslo</button>
                </form>
            <?php } elseif ($mode === 'request') { ?>
                <form action="reset_hasla.php" method="post" class="cms-form">
                    <input type="hidden" name="akcja" value="wyslij_link">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="reset-email">Adres e-mail przypisany do konta administratora:</label>
                    <input type="email" id="reset-email" name="email" required maxlength="254" autocomplete="email">

                    <button type="submit">Wyslij link resetujacy</button>
                </form>
            <?php } ?>

            <p style="margin-top: 15px;">
                <a href="admin/admin.php">Wroc do logowania</a> | <a href="index.php">Wroc do sklepu</a>
            </p>
        </section>
    </main>

    <footer>
        <hr>
        <p>Panel CMS | Wersja projektu: <strong>v1.8</strong></p>
    </footer>

</body>
</html>