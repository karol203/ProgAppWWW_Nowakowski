<?php
$isHttps = (!empty($_SERVER['HTTPS']) &&$_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps
]);
session_start();

if (empty($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {$_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

$httpCode = 200;
$successMessage = '';
$errorMessage = '';$loginMessage = '';

if (!empty($_SESSION['flash_sukces'])) {
    $successMessage =$_SESSION['flash_sukces'];
    unset($_SESSION['flash_sukces']);
}

function clearAdminSession(): void
{
    unset(
        $_SESSION['admin_zalogowany'],$_SESSION['admin_id'],
        $_SESSION['admin_session_version'],$_SESSION['csrf_admin']
    );
}

/**
 * Sprawdza stan zalogowania administratora oraz zgodnosc session_version z baza danych.
 *
 * @param PDO $pdoAuth Polaczenie PDO z uprawnieniami do tabeli admin_accounts.
 * @return bool Zwraca true dla waznej sesji administratora lub false po wyczyszczeniu sesji panelu.
 */
function SprawdzSesjeAdmina(PDO $pdoAuth): bool
{
    if (
        empty($_SESSION['admin_zalogowany']) ||$_SESSION['admin_zalogowany'] !== true ||
        empty($_SESSION['admin_id']) ||
        empty($_SESSION['admin_session_version'])
    ) {
        return false;
    }

    $stmt =$pdoAuth->prepare('SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$_SESSION['admin_id']]);
    $account =$stmt->fetch();

    if ($account === false || (int)$account['session_version'] !== (int)$_SESSION['admin_session_version']) {
        clearAdminSession();
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
        return false;
    }

    return true;
}

function verifyAdminCsrf(): bool
{
    if (!isset($_POST['csrf_token']) || !is_string($_POST['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_admin'],$_POST['csrf_token']);
}

function sanitizeHtml(string $dirtyHtml): string
{
    $config = HTMLPurifier_Config::createDefault();$config->set('Core.Encoding', 'UTF-8');
    $config->set('HTML.Doctype', 'HTML 4.01 Transitional');$config->set('HTML.Allowed', 'section[class|id],div[class|id],article[class|id],h2[class|id],h3[class|id],p[class|id|style],strong,em,b,i,br,hr,ul[class],ol[class],li[class],a[href|title|target|rel|class],img[src|alt|title|width|height|style|class],form[action|method|id|class],label[for|class],input[type|name|id|value|placeholder|required|min|max|step|class],select[name|id|required|class],option[value|selected],textarea[name|id|required|minlength|maxlength|rows|cols|class],span[id|style|class],button[type|id|class|aria-pressed],iframe[src|title|width|height|class|allowfullscreen]');
    $config->set('Attr.EnableID', true);$config->set('CSS.AllowedProperties', ['color', 'font-weight', 'max-width', 'height', 'margin-top', 'white-space']);
    $config->set('Attr.AllowedFrameTargets', ['_blank']);$config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://(www\.)?youtube\.com/embed/[a-zA-Z0-9_-]+$%');

    $purifier = new HTMLPurifier($config);
    return $purifier->purify($dirtyHtml);
}

function validatePageData(bool $isNew, mixed $rawAlias, mixed$rawTitle, mixed $rawContent, mixed$rawStatus): array
{
    if (!is_string($rawTitle) || !is_string($rawContent)) {
        return ['ok' => false, 'error' => 'Nieprawidlowy typ danych formularza.'];
    }

    $title = trim($rawTitle);
    $titleLength = mb_strlen($title, 'UTF-8');
    if ($titleLength < 1 ||$titleLength > 255) {
        return ['ok' => false, 'error' => 'Tytul strony musi miec od 1 do 255 znakow.'];
    }

    $alias = '';
    if ($isNew) {
        if (!is_string($rawAlias) || preg_match('/^[a-z0-9-]{1,20}$/',$rawAlias) !== 1) {
            return ['ok' => false, 'error' => 'Alias musi skladac sie z 1-20 malych liter a-z, cyfr lub lacznikow.'];
        }
        $alias =$rawAlias;
    }

    if ($rawStatus !== '0' &&$rawStatus !== '1') {
        return ['ok' => false, 'error' => 'Nieprawidlowa wartosc statusu publikacji.'];
    }
    $status = (int)$rawStatus;

    $cleanContent = trim(sanitizeHtml($rawContent));
    $contentBytes = strlen($cleanContent);
    if ($contentBytes === 0 ||$contentBytes > 60000) {
        return ['ok' => false, 'error' => 'Tresc HTML po oczyszczeniu nie moze byc pusta ani przekraczac 60 000 bajtow.'];
    }

    return [
        'ok' => true,
        'alias' => $alias,
        'title' => $title,
        'content' => $cleanContent,
        'status' => $status
    ];
}

function FormularzLogowania(string $message = ''): void
{
    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    echo '<section class="karta">';
    echo '<h2>Logowanie do panelu CMS</h2>';
    if ($message !== '') {
        echo '<p role="alert" style="color: #ff4444; font-weight: bold;">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    }
    echo '<form action="admin.php" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="login">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';
    echo '<label for="admin-login">Login administratora:</label>';
    echo '<input type="text" id="admin-login" name="login" required autocomplete="username">';
    echo '<label for="admin-haslo">Haslo administratora:</label>';
    echo '<input type="password" id="admin-haslo" name="haslo" required autocomplete="current-password">';
    echo '<button type="submit">Zaloguj do panelu</button>';
    echo '</form>';
    echo '<p style="margin-top: 15px;"><a href="../reset_hasla.php">Nie pamietam hasla</a> | <a href="../index.php">Wroc do sklepu</a></p>';
    echo '</section>';
}

function ListaPodstron(PDO $pdo): void
{
    $stmt =$pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id ASC');
    echo '<section class="karta">';
    echo '<h2>Lista podstron CMS</h2>';
    echo '<p><a href="admin.php?akcja=dodaj"><strong>+ Nowa podstrona</strong></a> | <a href="../index.php">Wroc do sklepu</a></p>';
    echo '<div style="overflow-x: auto;">';
    echo '<table style="width: 100%; border-collapse: collapse; margin-top: 15px;">';
    echo '<thead><tr>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">ID</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Alias</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Tytul</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Status</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Akcje</th>';
    echo '</tr></thead><tbody>';

    while ($row =$stmt->fetch()) {
        $id = (int)$row['id'];
        $alias = htmlspecialchars($row['alias'], ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars($row['page_title'], ENT_QUOTES, 'UTF-8');
        $statusLabel = ((int)$row['status'] === 1) ? 'Opublikowana (1)' : 'Szkic (0)';

        echo '<tr>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">' . $id . '</td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;"><code>' . $alias . '</code></td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">' . $title . '</td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">' . $statusLabel . '</td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">';
        echo '<a href="admin.php?akcja=edytuj&id=' . $id . '">Edytuj</a>';
        if ($row['alias'] !== 'glowna') {
            echo ' | <a href="admin.php?akcja=usun&id=' . $id . '">Usun</a>';
        }
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '</div>';
    echo '</section>';
}

function DodajNowaPodstrone(array $formData): void
{
    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    $alias = htmlspecialchars($formData['alias'], ENT_QUOTES, 'UTF-8');
    $title = htmlspecialchars($formData['title'], ENT_QUOTES, 'UTF-8');
    $content = htmlspecialchars($formData['content'], ENT_QUOTES, 'UTF-8');
    $checked = ($formData['status'] === '1') ? ' checked' : '';

    echo '<section class="karta">';
    echo '<h2>Dodaj nowa podstrone</h2>';
    echo '<form action="admin.php?akcja=dodaj" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="dodaj">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';

    echo '<label for="pole-alias">Alias URL (1-20 malych liter, cyfr lub lacznikow):</label>';
    echo '<input type="text" id="pole-alias" name="alias" value="' . $alias . '" required maxlength="20" pattern="[a-z0-9-]{1,20}">';

    echo '<label for="pole-tytul">Tytul strony (1-255 znakow):</label>';
    echo '<input type="text" id="pole-tytul" name="page_title" value="' . $title . '" required maxlength="255">';

    echo '<label for="pole-tresc">Tresc HTML podstrony:</label>';
    echo '<textarea id="pole-tresc" name="page_content" rows="12" required>' . $content . '</textarea>';

    echo '<label for="pole-status">';
    echo '<input type="checkbox" id="pole-status" name="status" value="1"' . $checked . '> Opublikuj strone od razu (status = 1)';
    echo '</label>';

    echo '<div style="margin-top: 15px; display: flex; gap: 10px;">';
    echo '<button type="submit">Zapisz nowa podstrone</button>';
    echo '<a href="admin.php">Anuluj i wroc do listy</a>';
    echo '</div>';
    echo '</form>';
    echo '</section>';
}

function EdytujPodstrone(PDO $pdo, int $id, ?array $overrideData = null): bool
{
    $stmt =$pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute([':id' =>$id]);
    $record =$stmt->fetch();

    if ($record === false) {
        return false;
    }

    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    $alias = htmlspecialchars($record['alias'], ENT_QUOTES, 'UTF-8');
    $title = htmlspecialchars($overrideData !== null ? $overrideData['title'] :$record['page_title'], ENT_QUOTES, 'UTF-8');
    $content = htmlspecialchars($overrideData !== null ? $overrideData['content'] :$record['page_content'], ENT_QUOTES, 'UTF-8');
    $currentStatus = ($overrideData !== null) ? $overrideData['status'] : (string)$record['status'];
    $checked = ($currentStatus === '1') ? ' checked' : '';
    $isHome = ($record['alias'] === 'glowna');

    echo '<section class="karta">';
    echo '<h2>Edytuj podstrone (ID: ' . (int)$record['id'] . ')</h2>';
    echo '<form action="admin.php?akcja=edytuj&id=' . (int)$record['id'] . '" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="edytuj">';
    echo '<input type="hidden" name="id" value="' . (int)$record['id'] . '">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';

    echo '<label for="pole-alias-readonly">Alias (niezmienny):</label>';
    echo '<input type="text" id="pole-alias-readonly" value="' . $alias . '" readonly disabled>';

    echo '<label for="pole-tytul">Tytul strony (1-255 znakow):</label>';
    echo '<input type="text" id="pole-tytul" name="page_title" value="' . $title . '" required maxlength="255">';

    echo '<label for="pole-tresc">Tresc HTML podstrony:</label>';
    echo '<textarea id="pole-tresc" name="page_content" rows="12" required>' . $content . '</textarea>';

    if ($isHome) {
        echo '<input type="hidden" name="status" value="1">';
        echo '<p><em>Strona glowna (<code>glowna</code>) musi pozostac opublikowana.</em></p>';
    } else {
        echo '<label for="pole-status">';
        echo '<input type="checkbox" id="pole-status" name="status" value="1"' . $checked . '> Strona opublikowana (status = 1)';
        echo '</label>';
    }

    echo '<div style="margin-top: 15px; display: flex; gap: 10px;">';
    echo '<button type="submit">Zapisz zmiany</button>';
    echo '<a href="admin.php">Anuluj i wroc do listy</a>';
    echo '</div>';
    echo '</form>';
    echo '</section>';
    return true;
}

function UsunPodstrone(PDO $pdo, int$id): string
{
    $stmt =$pdo->prepare('SELECT id, alias, page_title FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute([':id' =>$id]);
    $record =$stmt->fetch();

    if ($record === false) {
        return '404';
    }
    if ($record['alias'] === 'glowna') {
        return '409';
    }

    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    $title = htmlspecialchars($record['page_title'], ENT_QUOTES, 'UTF-8');
    $alias = htmlspecialchars($record['alias'], ENT_QUOTES, 'UTF-8');

    echo '<section class="karta">';
    echo '<h2>Potwierdzenie usuniecia podstrony</h2>';
    echo '<p>Czy na pewno chcesz trwale usunac podstrone <strong>' . $title . '</strong> (ID: ' . (int)$record['id'] . ', alias: <code>' .$alias . '</code>)?</p>';
    echo '<form action="admin.php?akcja=usun&id=' . (int)$record['id'] . '" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="usun">';
    echo '<input type="hidden" name="id" value="' . (int)$record['id'] . '">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';
    echo '<div style="margin-top: 15px; display: flex; gap: 10px;">';
    echo '<button type="submit">Potwierdz i usun podstrone</button>';
    echo '<a href="admin.php">Anuluj</a>';
    echo '</div>';
    echo '</form>';
    echo '</section>';
    return '200';
}

$allowedActions = ['lista', 'dodaj', 'edytuj', 'usun'];$getAction = 'lista';
if (isset($_GET['akcja'])) {
    if (!is_string($_GET['akcja']) || !in_array($_GET['akcja'], $allowedActions, true)) {
        $httpCode = 400;
        $errorMessage = 'Blad 400: Nieprawidlowa akcja panelu.';
    } else {
        $getAction =$_GET['akcja'];
    }
}

$formData = ['alias' => '', 'title' => '', 'content' => '', 'status' => '1'];

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/cfg_auth.php';
require_once __DIR__ . '/cfg_admin.php';

$isLoggedIn = SprawdzSesjeAdmina($pdoAuth);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (isset($_POST['akcja']) && is_string($_POST['akcja'])) ?$_POST['akcja'] : '';

    if (!verifyAdminCsrf()) {
        $httpCode = 403;
        $errorMessage = 'Blad 403: Nieprawidlowy lub brakujacy token bezpieczenstwa CSRF.';
    } elseif ($postAction === 'login') {
        $postLogin =$_POST['login'] ?? null;
        $postPassword =$_POST['haslo'] ?? null;

        if (!is_string($postLogin) || !is_string($postPassword)) {$httpCode = 400;
            $loginMessage = 'Nieprawidlowy format danych logowania.';
        } else {
            $cleanLogin = trim($postLogin);
            $accountStmt =$pdoAuth->prepare('SELECT id, password_hash, session_version FROM admin_accounts WHERE login = :login LIMIT 1');
            $accountStmt->execute([':login' =>$cleanLogin]);
            $account =$accountStmt->fetch();

            if ($account !== false && password_verify($postPassword,$account['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_zalogowany'] = true;
                $_SESSION['admin_id'] = (int)$account['id'];
                $_SESSION['admin_session_version'] = (int)$account['session_version'];
                $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));$_SESSION['flash_sukces'] = 'Zalogowano pomyslnie do panelu CMS.';
                header('Location: admin.php', true, 303);
                exit;
            } else {
                $loginMessage = 'Nieprawidlowy login lub haslo.';
            }
        }
    } elseif (!$isLoggedIn) {$httpCode = 403;
        $errorMessage = 'Blad 403: Brak uprawnien lub sesja wygasla. Zaloguj sie ponownie.';
    } elseif ($postAction === 'logout') {
        clearAdminSession();
        session_regenerate_id(true);
        header('Location: admin.php', true, 303);
        exit;
    } elseif ($postAction === 'dodaj') {
        $getAction = 'dodaj';
        $rawAlias = $_POST['alias'] ?? '';
        $rawTitle = $_POST['page_title'] ?? '';
        $rawContent = $_POST['page_content'] ?? '';
        $rawStatus = $_POST['status'] ?? '0';

        if (!is_string($rawStatus)) {
            $httpCode = 400;
            $errorMessage = 'Blad 400: Nieprawidlowa wartosc statusu.';
        } else {
            $formData = [
                'alias' => is_string($rawAlias) ? $rawAlias : '',
                'title' => is_string($rawTitle) ? $rawTitle : '',
                'content' => is_string($rawContent) ? $rawContent : '',
                'status' => $rawStatus
            ];

            $validation = validatePageData(true, $rawAlias, $rawTitle, $rawContent, $rawStatus);
            if (!$validation['ok']) {
                $httpCode = 400;
                $errorMessage = 'Blad 400: ' . $validation['error'];
            } else {
                $checkStmt = $pdoAdmin->prepare('SELECT id FROM page_list WHERE alias = :alias LIMIT 1');
                $checkStmt->execute([':alias' => $validation['alias']]);
                if ($checkStmt->fetch() !== false) {
                    $httpCode = 409;
                    $errorMessage = 'Blad 409: Podany alias juz istnieje w bazie danych.';
                } else {
                    $insertStmt = $pdoAdmin->prepare('INSERT INTO page_list (alias, page_title, page_content, status) VALUES (:alias, :title, :content, :status)');
                    $insertStmt->execute([
                        ':alias' => $validation['alias'],
                        ':title' => $validation['title'],
                        ':content' => $validation['content'],
                        ':status' => $validation['status']
                    ]);
                    $_SESSION['flash_sukces'] = 'Dodano nowa podstrone.';
                    header('Location: admin.php', true, 303);
                    exit;
                }
            }
        }
    } elseif ($postAction === 'edytuj') {
        $getAction = 'edytuj';
        $postId = $_POST['id'] ?? null;

        if (!is_string($postId) || preg_match('/^[1-9][0-9]*$/', $postId) !== 1) {
            $httpCode = 400;
            $errorMessage = 'Blad 400: Nieprawidlowy identyfikator rekordu.';
        } else {
            $recordId = (int)$postId;
            $_GET['id'] = (string)$recordId;

            $existsStmt = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
            $existsStmt->execute([':id' => $recordId]);
            $existingRecord = $existsStmt->fetch();

            if ($existingRecord === false) {
                $httpCode = 404;
                $errorMessage = 'Blad 404: Wybrana podstrona nie istnieje.';
            } else {
                $rawTitle = $_POST['page_title'] ?? '';
                $rawContent = $_POST['page_content'] ?? '';
                $rawStatus = $_POST['status'] ?? '0';

                if (!is_string($rawStatus)) {
                    $httpCode = 400;
                    $errorMessage = 'Blad 400: Nieprawidlowa wartosc statusu.';
                } elseif ($existingRecord['alias'] === 'glowna' && $rawStatus !== '1') {
                    $httpCode = 409;
                    $errorMessage = 'Blad 409: Strona glowna (glowna) nie moze zostac wylaczona.';
                } else {
                    $formData = [
                        'alias' => $existingRecord['alias'],
                        'title' => is_string($rawTitle) ? $rawTitle : '',
                        'content' => is_string($rawContent) ? $rawContent : '',
                        'status' => $rawStatus
                    ];

                    $validation = validatePageData(false, '', $rawTitle, $rawContent, $rawStatus);
                    if (!$validation['ok']) {
                        $httpCode = 400;
                        $errorMessage = 'Blad 400: ' . $validation['error'];
                    } else {
                        $updateStmt = $pdoAdmin->prepare('UPDATE page_list SET page_title = :title, page_content = :content, status = :status WHERE id = :id');
                        $updateStmt->execute([
                            ':title' => $validation['title'],
                            ':content' => $validation['content'],
                            ':status' => $validation['status'],
                            ':id' => $recordId
                        ]);
                        $_SESSION['flash_sukces'] = 'Zapisano zmiany w podstronie.';
                        header('Location: admin.php', true, 303);
                        exit;
                    }
                }
            }
        }
    } elseif ($postAction === 'usun') {
        $postId = $_POST['id'] ?? null;

        if (!is_string($postId) || preg_match('/^[1-9][0-9]*$/', $postId) !== 1) {
            $httpCode = 400;
            $errorMessage = 'Blad 400: Nieprawidlowy identyfikator rekordu do usuniecia.';
        } else {
            $recordId = (int)$postId;
            $existsStmt = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
            $existsStmt->execute([':id' => $recordId]);
            $existingRecord = $existsStmt->fetch();

            if ($existingRecord === false) {
                $httpCode = 404;
                $errorMessage = 'Blad 404: Podstrona do usuniecia nie istnieje.';
            } elseif ($existingRecord['alias'] === 'glowna') {
                $httpCode = 409;
                $errorMessage = 'Blad 409: Nie mozna usunac strony glownej (glowna).';
            } else {
                $deleteStmt = $pdoAdmin->prepare('DELETE FROM page_list WHERE id = :id');
                $deleteStmt->execute([':id' => $recordId]);
                $_SESSION['flash_sukces'] = 'Podstrona zostala usunieta.';
                header('Location: admin.php', true, 303);
                exit;
            }
        }
    } else {
        $httpCode = 400;
        $errorMessage = 'Blad 400: Nieznana operacja formularza.';
    }
}

http_response_code($httpCode);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel administracyjny CMS - v1.8</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="../js/main.js" defer></script>
</head>
<body>

    <header class="top-bar">
        <div class="top-lewa">
            <h1>Panel administracyjny CMS</h1>
            <p>Zarzadzanie podstronami sklepu (wersja <strong>v1.8</strong>)</p>
        </div>
        <div class="top-prawa" style="display: flex; gap: 10px; align-items: center;">
            <button type="button" id="theme-toggle">Tryb jasny</button>
            <?php if ($isLoggedIn) { ?>
                <form action="admin.php" method="post" style="margin: 0;">
                    <input type="hidden" name="akcja" value="logout">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit">Wyloguj</button>
                </form>
            <?php } ?>
        </div>
    </header>

    <main>
        <?php if ($successMessage !== '') { ?>
            <section class="karta" role="status" style="border-color: #2ecc71;">
                <p><strong><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            </section>
        <?php } ?>

        <?php if ($errorMessage !== '') { ?>
            <section class="karta" role="alert" style="border-color: #ff4444;">
                <p style="color: #ff4444;"><strong><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            </section>
        <?php } ?>

        <?php
        if (!$isLoggedIn) {
            FormularzLogowania($loginMessage);
        } elseif ($getAction === 'dodaj') {
            DodajNowaPodstrone($formData);
        } elseif ($getAction === 'edytuj') {
            $getId = $_GET['id'] ?? null;
            if (!is_string($getId) || preg_match('/^[1-9][0-9]*$/', $getId) !== 1) {
                http_response_code(400);
                echo '<section class="karta" role="alert"><p>Blad 400: Nieprawidlowy parametr ID.</p><p><a href="admin.php">Wroc do listy</a></p></section>';
            } else {
                $editData = ($_SERVER['REQUEST_METHOD'] === 'POST' && $httpCode !== 200) ? $formData : null;
                $found = EdytujPodstrone($pdoAdmin, (int)$getId, $editData);
                if (!$found) {
                    http_response_code(404);
                    echo '<section class="karta" role="alert"><p>Blad 404: Wybrana podstrona nie istnieje.</p><p><a href="admin.php">Wroc do listy</a></p></section>';
                }
            }
        } elseif ($getAction === 'usun') {
            $getId = $_GET['id'] ?? null;
            if (!is_string($getId) || preg_match('/^[1-9][0-9]*$/', $getId) !== 1) {
                http_response_code(400);
                echo '<section class="karta" role="alert"><p>Blad 400: Nieprawidlowy parametr ID.</p><p><a href="admin.php">Wroc do listy</a></p></section>';
            } else {
                $deleteResult = UsunPodstrone($pdoAdmin, (int)$getId);
                if ($deleteResult === '404') {
                    http_response_code(404);
                    echo '<section class="karta" role="alert"><p>Blad 404: Podstrona nie istnieje.</p><p><a href="admin.php">Wroc do listy</a></p></section>';
                } elseif ($deleteResult === '409') {
                    http_response_code(409);
                    echo '<section class="karta" role="alert"><p>Blad 409: Nie mozna usunac strony glownej (glowna).</p><p><a href="admin.php">Wroc do listy</a></p></section>';
                }
            }
        } else {
            ListaPodstron($pdoAdmin);
        }
        ?>
    </main>

    <footer>
        <hr>
        <p>Panel CMS | Wersja projektu: <strong>v1.8</strong></p>
    </footer>

</body>
</html>