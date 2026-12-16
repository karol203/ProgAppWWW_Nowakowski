<?php
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps
]);
session_start();

$projectId = 'sklep-demo';
$projectVersion = 'v1.8';

$httpCode = 200;
$activeAlias = 'glowna';
$viewTitle = '';
$viewContent = '';
$errorMessage = '';
$menuItems = [];

if (!isset($_GET['idp']) || $_GET['idp'] === '') {
    $activeAlias = 'glowna';
} elseif (!is_string($_GET['idp']) || preg_match('/^[a-z0-9-]{1,20}$/', $_GET['idp']) !== 1) {
    $httpCode = 404;
    $activeAlias = '';
    $viewTitle = '404 Nie znaleziono podstrony';
    $errorMessage = 'Blad 404: Nieprawidlowy adres lub podana podstrona nie istnieje.';
} else {
    $activeAlias = $_GET['idp'];
}

try {
    require_once __DIR__ . '/cfg.php';
    require_once __DIR__ . '/showpage.php';
    require_once __DIR__ . '/contact.php';

    $stmtMenu = $pdo->query('SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id');
    $menuItems = $stmtMenu->fetchAll();

    if ($httpCode === 200) {
        $pageRecord = PokazPodstrone($pdo, $activeAlias);

        if ($pageRecord === null) {
            $httpCode = 404;
            $activeAlias = '';
            $viewTitle = '404 Nie znaleziono podstrony';
            $errorMessage = 'Blad 404: Podana podstrona nie istnieje lub nie zostala opublikowana.';
        } else {
            $viewTitle = $pageRecord['page_title'];
            $viewContent = $pageRecord['page_content'];

            if ($activeAlias === 'kontakt') {
                $contactValues = [];
                $contactErrors = [];
                $contactSent = (isset($_GET['wyslano']) && $_GET['wyslano'] === '1');

                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    $contactResult = WyslijMailKontakt();
                    $httpCode = $contactResult['http_code'];
                    $contactValues = $contactResult['values'];
                    $contactErrors = $contactResult['errors'];
                }

                $viewContent .= PokazKontakt($contactValues, $contactErrors, $contactSent);
            }
        }
    }
} catch (Throwable $e) {
    $httpCode = 500;
    $menuItems = [];
    $activeAlias = '';
    $viewTitle = '500 Blad serwera';
    $errorMessage = 'Blad 500: Chwilowy problem z polaczeniem z baza danych. Sprobuj ponownie pozniej.';

    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0777, true);
    }
    $logEntry = '[' . date('Y-m-d H:i:s') . '] Awaria bazy: ' . $e->getMessage() . PHP_EOL;
    file_put_contents($logDir . '/error.log', $logEntry, FILE_APPEND);
}

http_response_code($httpCode);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($viewTitle, ENT_QUOTES, 'UTF-8'); ?> - Sklep komputerowy</title>
    <link rel="stylesheet" href="css/style.css">
    <script src="vendor/jquery-4.0.0.min.js" defer></script>
    <script src="js/main.js" defer></script>
    <script src="js/lab3.js" defer></script>
</head>
<body>

    <header class="top-bar">
        <div class="top-lewa">
            <h1>Sklep z akcesoriami komputerowymi</h1>
            <p>Widok: <strong><?php echo htmlspecialchars($viewTitle, ENT_QUOTES, 'UTF-8'); ?></strong></p>
        </div>
        <div class="top-prawa">
            <div class="motyw-kontener">
                <button type="button" id="theme-toggle">Tryb jasny</button>
            </div>
        </div>
    </header>

    <nav>
        <ul class="ul-nav">
            <?php foreach ($menuItems as $item) { ?>
                <li>
                    <h2>
                        <a href="index.php?idp=<?php echo htmlspecialchars($item['alias'], ENT_QUOTES, 'UTF-8'); ?>"<?php if ($activeAlias === $item['alias'] && $httpCode === 200) echo ' aria-current="page"'; ?>>
                            <?php echo htmlspecialchars($item['page_title'], ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    </h2>
                </li>
            <?php } ?>
            <li>
                <h2><a href="lab4.php">Katalog PHP</a></h2>
            </li>
            <li>
                <h2><a href="admin/admin.php">Panel CMS</a></h2>
            </li>
        </ul>
    </nav>

    <main>
        <?php if ($httpCode !== 200) { ?>
            <section class="karta" role="alert">
                <h2><?php echo htmlspecialchars($viewTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
                <p><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></p>
                <p><a href="index.php">Powrót do strony głównej</a></p>
            </section>
        <?php } else { ?>
            <?php echo $viewContent; ?>
        <?php } ?>
    </main>

    <footer>
        <hr>
        <p>Identyfikator projektu: <strong><?php echo htmlspecialchars($projectId, ENT_QUOTES, 'UTF-8'); ?></strong> | Wersja: <strong><?php echo htmlspecialchars($projectVersion, ENT_QUOTES, 'UTF-8'); ?></strong></p>
    </footer>

</body>
</html>