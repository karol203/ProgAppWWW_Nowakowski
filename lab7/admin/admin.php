<?php
// Pseudokod obslugi zapisu i uprawnien w panelu CMS:
// 1. Ustaw bezpieczne parametry ciasteczka sesji (HttpOnly, SameSite=Lax, Secure dla HTTPS) i uruchom sesje przed wyslaniem HTML.
// 2. Utworz token CSRF w $_SESSION['csrf_admin'] (jesli nie istnieje).
// 3. Obsluz logowanie (POST akcja=login):
//    - Sprawdz token CSRF (hash_equals) -> brak/blad zwraca HTTP 403.
//    - Zweryfikuj typ tekstowy loginu i hasla oraz poprawnosc przez password_verify().
//    - Sukces: wygeneruj nowe ID sesji (session_regenerate_id(true)), ustaw flage $_SESSION['admin_zalogowany'] = true,
//      odswiez token CSRF i wykonaj przekierowanie 303 See Other.
//    - Blad: zapisz komunikat „Nieprawidłowy login lub hasło” i pokaz ponownie formularz.
// 4. SPRAWDZENIE UPRAWNIEN: Jesli brak flagi $_SESSION['admin_zalogowany']:
//    - Dla zadania POST (np. proba zapisu/usuniecia bez logowania) -> ustaw kod HTTP 403 i zakoncz przed operacja na bazie.
//    - Dla zadania GET -> wyswietl wylacznie FormularzLogowania() i zakoncz skrypt.
// 5. Po zalogowaniu obsluz zadania POST (wylogowanie, dodanie, edycja, usuniecie):
//    - Sprawdz token CSRF (blad -> HTTP 403).
//    - Wylogowanie: usun tylko flage admina i token CSRF (zachowaj wybor z lab4.php w sesji) -> przekierowanie 303.
//    - Zapis/Edycja/Usuniecie: zweryfikuj typy i dlugosci danych na serwerze (blad -> HTTP 400).
//    - Dla edycji/usuniecia sprawdz czy rekord istnieje (brak -> HTTP 404).
//    - Zablokuj wylaczenie lub usuniecie strony o aliasie 'glowna' oraz duplikat aliasu (blad -> HTTP 409).
//    - Oczysc tresc HTML przez HTML Purifier (dozwolone tagi, klasy, id oraz bezpieczne iframe YouTube).
//    - Wykonaj zapytanie parametryzowane PDO (INSERT / UPDATE / DELETE z WHERE id = :id) -> przekierowanie 303.
// 6. W razie wyjatku bazy danych (Throwable) -> zapisz szczegoly do logs/error.log i zwroc kod HTTP 500.

$czyHttps = (!empty($_SERVER['HTTPS']) and $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $czyHttps
]);
session_start();

if (empty($_SESSION['csrf_admin']) or !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

$kodHttp = 200;
$komunikatSukcesu = '';
$komunikatBledu = '';
$komunikatLogowania = '';

if (!empty($_SESSION['flash_sukces'])) {
    $komunikatSukcesu = $_SESSION['flash_sukces'];
    unset($_SESSION['flash_sukces']);
}

function SprawdzCsrf() {
    if (!isset($_POST['csrf_token']) or !is_string($_POST['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_admin'], $_POST['csrf_token']);
}

function OczyscHtml($brudnyHtml) {
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
    $config->set('HTML.Allowed', 'section[class|id],div[class|id],article[class|id],h2[class|id],h3[class|id],p[class|id|style],strong,em,b,i,br,hr,ul[class],ol[class],li[class],a[href|title|target|rel|class],img[src|alt|title|width|height|style|class],form[action|method|id|class],label[for|class],input[type|name|id|value|placeholder|required|min|max|step|class],select[name|id|required|class],option[value|selected],textarea[name|id|required|minlength|maxlength|rows|cols|class],span[id|style|class],button[type|id|class|aria-pressed],iframe[src|title|width|height|class|allowfullscreen]');
    $config->set('Attr.EnableID', true);
    $config->set('CSS.AllowedProperties', ['color', 'font-weight', 'max-width', 'height', 'margin-top', 'white-space']);
    $config->set('Attr.AllowedFrameTargets', ['_blank']);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://(www\.)?youtube\.com/embed/[a-zA-Z0-9_-]+$%');

    $purifier = new HTMLPurifier($config);
    return $purifier->purify($brudnyHtml);
}

function WalidujDaneStrony($czyNowa, $surowyAlias, $surowyTytul, $surowaTresc, $surowyStatus) {
    if (!is_string($surowyTytul) or !is_string($surowaTresc)) {
        return ['ok' => false, 'blad' => 'Nieprawidłowy typ danych formularza.'];
    }

    $tytul = trim($surowyTytul);
    $dlugoscTytulu = mb_strlen($tytul, 'UTF-8');
    if ($dlugoscTytulu < 1 or $dlugoscTytulu > 255) {
        return ['ok' => false, 'blad' => 'Tytuł strony musi mieć od 1 do 255 znaków.'];
    }

    $alias = '';
    if ($czyNowa) {
        if (!is_string($surowyAlias) or preg_match('/^[a-z0-9-]{1,20}$/', $surowyAlias) !== 1) {
            return ['ok' => false, 'blad' => 'Alias musi składać się z 1-20 małych liter a-z, cyfr lub łączników.'];
        }
        $alias = $surowyAlias;
    }

    if ($surowyStatus !== '0' and $surowyStatus !== '1') {
        return ['ok' => false, 'blad' => 'Nieprawidłowa wartość statusu publikacji.'];
    }
    $status = (int)$surowyStatus;

    $czystaTresc = trim(OczyscHtml($surowaTresc));
    $bajtyTresci = strlen($czystaTresc);
    if ($bajtyTresci === 0 or $bajtyTresci > 60000) {
        return ['ok' => false, 'blad' => 'Treść HTML po oczyszczeniu nie może być pusta ani przekraczać 60 000 bajtów.'];
    }

    return [
        'ok' => true,
        'alias' => $alias,
        'tytul' => $tytul,
        'tresc' => $czystaTresc,
        'status' => $status
    ];
}

function FormularzLogowania($komunikat = '') {
    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    echo '<section class="karta">';
    echo '<h2>Logowanie do panelu CMS</h2>';
    if ($komunikat !== '') {
        echo '<p role="alert" style="color: #ff4444; font-weight: bold;">' . htmlspecialchars($komunikat, ENT_QUOTES, 'UTF-8') . '</p>';
    }
    echo '<form action="admin.php" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="login">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';
    echo '<label for="admin-login">Login administratora:</label>';
    echo '<input type="text" id="admin-login" name="login" required autocomplete="username">';
    echo '<label for="admin-haslo">Hasło administratora:</label>';
    echo '<input type="password" id="admin-haslo" name="haslo" required autocomplete="current-password">';
    echo '<button type="submit">Zaloguj do panelu</button>';
    echo '</form>';
    echo '<p style="margin-top: 15px;"><a href="../index.php">Wróć do sklepu</a></p>';
    echo '</section>';
}

function ListaPodstron($pdo) {
    $stmt = $pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id ASC');
    echo '<section class="karta">';
    echo '<h2>Lista podstron CMS</h2>';
    echo '<p><a href="admin.php?akcja=dodaj"><strong>+ Nowa podstrona</strong></a> | <a href="../index.php">Wróć do sklepu</a></p>';
    echo '<div style="overflow-x: auto;">';
    echo '<table style="width: 100%; border-collapse: collapse; margin-top: 15px;">';
    echo '<thead><tr>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">ID</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Alias</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Tytuł</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Status</th>';
    echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #666;">Akcje</th>';
    echo '</tr></thead><tbody>';

    while ($wiersz = $stmt->fetch()) {
        $id = (int)$wiersz['id'];
        $alias = htmlspecialchars($wiersz['alias'], ENT_QUOTES, 'UTF-8');
        $tytul = htmlspecialchars($wiersz['page_title'], ENT_QUOTES, 'UTF-8');
        $statusOpis = ((int)$wiersz['status'] === 1) ? 'Opublikowana (1)' : 'Szkic (0)';

        echo '<tr>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">' . $id . '</td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;"><code>' . $alias . '</code></td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">' . $tytul . '</td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">' . $statusOpis . '</td>';
        echo '<td style="padding: 8px; border-bottom: 1px solid #444;">';
        echo '<a href="admin.php?akcja=edytuj&id=' . $id . '">Edytuj</a>';
        if ($wiersz['alias'] !== 'glowna') {
            echo ' | <a href="admin.php?akcja=usun&id=' . $id . '">Usuń</a>';
        }
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '</div>';
    echo '</section>';
}

function DodajNowaPodstrone($daneWypelnione) {
    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    $alias = htmlspecialchars($daneWypelnione['alias'], ENT_QUOTES, 'UTF-8');
    $tytul = htmlspecialchars($daneWypelnione['tytul'], ENT_QUOTES, 'UTF-8');
    $tresc = htmlspecialchars($daneWypelnione['tresc'], ENT_QUOTES, 'UTF-8');
    $zaznaczony = ($daneWypelnione['status'] === '1') ? ' checked' : '';

    echo '<section class="karta">';
    echo '<h2>Dodaj nową podstronę</h2>';
    echo '<form action="admin.php?akcja=dodaj" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="dodaj">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';

    echo '<label for="pole-alias">Alias URL (1-20 małych liter, cyfr lub łączników):</label>';
    echo '<input type="text" id="pole-alias" name="alias" value="' . $alias . '" required maxlength="20" pattern="[a-z0-9-]{1,20}">';

    echo '<label for="pole-tytul">Tytuł strony (1-255 znaków):</label>';
    echo '<input type="text" id="pole-tytul" name="page_title" value="' . $tytul . '" required maxlength="255">';

    echo '<label for="pole-tresc">Treść HTML podstrony:</label>';
    echo '<textarea id="pole-tresc" name="page_content" rows="12" required>' . $tresc . '</textarea>';

    echo '<label for="pole-status">';
    echo '<input type="checkbox" id="pole-status" name="status" value="1"' . $zaznaczony . '> Opublikuj stronę od razu (status = 1)';
    echo '</label>';

    echo '<div style="margin-top: 15px; display: flex; gap: 10px;">';
    echo '<button type="submit">Zapisz nową podstronę</button>';
    echo '<a href="admin.php">Anuluj i wróć do listy</a>';
    echo '</div>';
    echo '</form>';
    echo '</section>';
}

function EdytujPodstrone($pdo, $id, $daneNadpisane = null) {
    $stmt = $pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $rekord = $stmt->fetch();

    if ($rekord === false) {
        return false;
    }

    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    $alias = htmlspecialchars($rekord['alias'], ENT_QUOTES, 'UTF-8');
    $tytul = htmlspecialchars($daneNadpisane !== null ? $daneNadpisane['tytul'] : $rekord['page_title'], ENT_QUOTES, 'UTF-8');
    $tresc = htmlspecialchars($daneNadpisane !== null ? $daneNadpisane['tresc'] : $rekord['page_content'], ENT_QUOTES, 'UTF-8');
    $statusAktualny = ($daneNadpisane !== null) ? $daneNadpisane['status'] : (string)$rekord['status'];
    $zaznaczony = ($statusAktualny === '1') ? ' checked' : '';
    $czyGlowna = ($rekord['alias'] === 'glowna');

    echo '<section class="karta">';
    echo '<h2>Edytuj podstronę (ID: ' . (int)$rekord['id'] . ')</h2>';
    echo '<form action="admin.php?akcja=edytuj&id=' . (int)$rekord['id'] . '" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="edytuj">';
    echo '<input type="hidden" name="id" value="' . (int)$rekord['id'] . '">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';

    echo '<label for="pole-alias-readonly">Alias (niezmienny):</label>';
    echo '<input type="text" id="pole-alias-readonly" value="' . $alias . '" readonly disabled>';

    echo '<label for="pole-tytul">Tytuł strony (1-255 znaków):</label>';
    echo '<input type="text" id="pole-tytul" name="page_title" value="' . $tytul . '" required maxlength="255">';

    echo '<label for="pole-tresc">Treść HTML podstrony:</label>';
    echo '<textarea id="pole-tresc" name="page_content" rows="12" required>' . $tresc . '</textarea>';

    if ($czyGlowna) {
        echo '<input type="hidden" name="status" value="1">';
        echo '<p><em>Strona główna (<code>glowna</code>) musi pozostać opublikowana.</em></p>';
    } else {
        echo '<label for="pole-status">';
        echo '<input type="checkbox" id="pole-status" name="status" value="1"' . $zaznaczony . '> Strona opublikowana (status = 1)';
        echo '</label>';
    }

    echo '<div style="margin-top: 15px; display: flex; gap: 10px;">';
    echo '<button type="submit">Zapisz zmiany</button>';
    echo '<a href="admin.php">Anuluj i wróć do listy</a>';
    echo '</div>';
    echo '</form>';
    echo '</section>';
    return true;
}

function UsunPodstrone($pdo, $id) {
    $stmt = $pdo->prepare('SELECT id, alias, page_title FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $rekord = $stmt->fetch();

    if ($rekord === false) {
        return '404';
    }
    if ($rekord['alias'] === 'glowna') {
        return '409';
    }

    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    $tytul = htmlspecialchars($rekord['page_title'], ENT_QUOTES, 'UTF-8');
    $alias = htmlspecialchars($rekord['alias'], ENT_QUOTES, 'UTF-8');

    echo '<section class="karta">';
    echo '<h2>Potwierdzenie usunięcia podstrony</h2>';
    echo '<p>Czy na pewno chcesz trwale usunąć podstronę <strong>' . $tytul . '</strong> (ID: ' . (int)$rekord['id'] . ', alias: <code>' . $alias . '</code>)?</p>';
    echo '<form action="admin.php?akcja=usun&id=' . (int)$rekord['id'] . '" method="post" class="cms-form">';
    echo '<input type="hidden" name="akcja" value="usun">';
    echo '<input type="hidden" name="id" value="' . (int)$rekord['id'] . '">';
    echo '<input type="hidden" name="csrf_token" value="' . $token . '">';
    echo '<div style="margin-top: 15px; display: flex; gap: 10px;">';
    echo '<button type="submit">Potwierdź i usuń podstronę</button>';
    echo '<a href="admin.php">Anuluj</a>';
    echo '</div>';
    echo '</form>';
    echo '</section>';
    return '200';
}

$dozwoloneAkcje = ['lista', 'dodaj', 'edytuj', 'usun'];
$akcjaGet = 'lista';
if (isset($_GET['akcja'])) {
    if (!is_string($_GET['akcja']) or !in_array($_GET['akcja'], $dozwoloneAkcje, true)) {
        $kodHttp = 400;
        $komunikatBledu = 'Błąd 400: Nieprawidłowa akcja panelu.';
    } else {
        $akcjaGet = $_GET['akcja'];
    }
}

$daneFormularza = ['alias' => '', 'tytul' => '', 'tresc' => '', 'status' => '1'];
$czyZalogowany = (!empty($_SESSION['admin_zalogowany']) and $_SESSION['admin_zalogowany'] === true);
$pdoAdmin = null;

try {
    require_once dirname(__DIR__) . '/vendor/autoload.php';
    require_once __DIR__ . '/cfg_admin.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $akcjaPost = (isset($_POST['akcja']) and is_string($_POST['akcja'])) ? $_POST['akcja'] : '';

        if (!SprawdzCsrf()) {
            $kodHttp = 403;
            $komunikatBledu = 'Błąd 403: Nieprawidłowy lub brakujący token bezpieczeństwa CSRF.';
        } elseif ($akcjaPost === 'login') {
            $loginPost = isset($_POST['login']) ? $_POST['login'] : null;
            $hasloPost = isset($_POST['haslo']) ? $_POST['haslo'] : null;

            if (!is_string($loginPost) or !is_string($hasloPost)) {
                $kodHttp = 400;
                $komunikatLogowania = 'Nieprawidłowy format danych logowania.';
            } elseif ($loginPost === $adminLogin and password_verify($hasloPost, $adminPassHash)) {
                session_regenerate_id(true);
                $_SESSION['admin_zalogowany'] = true;
                $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                $_SESSION['flash_sukces'] = 'Zalogowano pomyślnie do panelu CMS.';
                header('Location: admin.php', true, 303);
                exit;
            } else {
                $komunikatLogowania = 'Nieprawidłowy login lub hasło.';
            }
        } elseif (!$czyZalogowany) {
            $kodHttp = 403;
            $komunikatBledu = 'Błąd 403: Brak uprawnień. Zaloguj się do panelu administratora.';
        } elseif ($akcjaPost === 'logout') {
            unset($_SESSION['admin_zalogowany'], $_SESSION['csrf_admin']);
            session_regenerate_id(true);
            header('Location: admin.php', true, 303);
            exit;
        } elseif ($akcjaPost === 'dodaj') {
            $akcjaGet = 'dodaj';
            $surowyAlias = isset($_POST['alias']) ? $_POST['alias'] : '';
            $surowyTytul = isset($_POST['page_title']) ? $_POST['page_title'] : '';
            $surowaTresc = isset($_POST['page_content']) ? $_POST['page_content'] : '';
            $surowyStatus = isset($_POST['status']) ? $_POST['status'] : '0';

            if (!is_string($surowyStatus)) {
                $kodHttp = 400;
                $komunikatBledu = 'Błąd 400: Nieprawidłowa wartość statusu.';
            } else {
                $daneFormularza = [
                    'alias' => is_string($surowyAlias) ? $surowyAlias : '',
                    'tytul' => is_string($surowyTytul) ? $surowyTytul : '',
                    'tresc' => is_string($surowaTresc) ? $surowaTresc : '',
                    'status' => $surowyStatus
                ];

                $wynikWalidacji = WalidujDaneStrony(true, $surowyAlias, $surowyTytul, $surowaTresc, $surowyStatus);
                if (!$wynikWalidacji['ok']) {
                    $kodHttp = 400;
                    $komunikatBledu = 'Błąd 400: ' . $wynikWalidacji['blad'];
                } else {
                    $stmtSpr = $pdoAdmin->prepare('SELECT id FROM page_list WHERE alias = :alias LIMIT 1');
                    $stmtSpr->execute([':alias' => $wynikWalidacji['alias']]);
                    if ($stmtSpr->fetch() !== false) {
                        $kodHttp = 409;
                        $komunikatBledu = 'Błąd 409: Podany alias już istnieje w bazie danych.';
                    } else {
                        $stmtIns = $pdoAdmin->prepare('INSERT INTO page_list (alias, page_title, page_content, status) VALUES (:alias, :tytul, :tresc, :status)');
                        $stmtIns->execute([
                            ':alias' => $wynikWalidacji['alias'],
                            ':tytul' => $wynikWalidacji['tytul'],
                            ':tresc' => $wynikWalidacji['tresc'],
                            ':status' => $wynikWalidacji['status']
                        ]);
                        $_SESSION['flash_sukces'] = 'Dodano nową podstronę.';
                        header('Location: admin.php', true, 303);
                        exit;
                    }
                }
            }
        } elseif ($akcjaPost === 'edytuj') {
            $akcjaGet = 'edytuj';
            $idPost = isset($_POST['id']) ? $_POST['id'] : null;

            if (!is_string($idPost) or preg_match('/^[1-9][0-9]*$/', $idPost) !== 1) {
                $kodHttp = 400;
                $komunikatBledu = 'Błąd 400: Nieprawidłowy identyfikator rekordu.';
            } else {
                $idLiczba = (int)$idPost;
                $_GET['id'] = (string)$idLiczba;

                $stmtIstnieje = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
                $stmtIstnieje->execute([':id' => $idLiczba]);
                $rekordIstniejacy = $stmtIstnieje->fetch();

                if ($rekordIstniejacy === false) {
                    $kodHttp = 404;
                    $komunikatBledu = 'Błąd 404: Wybrana podstrona nie istnieje.';
                } else {
                    $surowyTytul = isset($_POST['page_title']) ? $_POST['page_title'] : '';
                    $surowaTresc = isset($_POST['page_content']) ? $_POST['page_content'] : '';
                    $surowyStatus = isset($_POST['status']) ? $_POST['status'] : '0';

                    if (!is_string($surowyStatus)) {
                        $kodHttp = 400;
                        $komunikatBledu = 'Błąd 400: Nieprawidłowa wartość statusu.';
                    } elseif ($rekordIstniejacy['alias'] === 'glowna' and $surowyStatus !== '1') {
                        $kodHttp = 409;
                        $komunikatBledu = 'Błąd 409: Strona główna (glowna) nie może zostać wyłączona.';
                    } else {
                        $daneFormularza = [
                            'alias' => $rekordIstniejacy['alias'],
                            'tytul' => is_string($surowyTytul) ? $surowyTytul : '',
                            'tresc' => is_string($surowaTresc) ? $surowaTresc : '',
                            'status' => $surowyStatus
                        ];

                        $wynikWalidacji = WalidujDaneStrony(false, '', $surowyTytul, $surowaTresc, $surowyStatus);
                        if (!$wynikWalidacji['ok']) {
                            $kodHttp = 400;
                            $komunikatBledu = 'Błąd 400: ' . $wynikWalidacji['blad'];
                        } else {
                            $stmtUpd = $pdoAdmin->prepare('UPDATE page_list SET page_title = :tytul, page_content = :tresc, status = :status WHERE id = :id');
                            $stmtUpd->execute([
                                ':tytul' => $wynikWalidacji['tytul'],
                                ':tresc' => $wynikWalidacji['tresc'],
                                ':status' => $wynikWalidacji['status'],
                                ':id' => $idLiczba
                            ]);
                            $_SESSION['flash_sukces'] = 'Zapisano zmiany w podstronie.';
                            header('Location: admin.php', true, 303);
                            exit;
                        }
                    }
                }
            }
        } elseif ($akcjaPost === 'usun') {
            $idPost = isset($_POST['id']) ? $_POST['id'] : null;

            if (!is_string($idPost) or preg_match('/^[1-9][0-9]*$/', $idPost) !== 1) {
                $kodHttp = 400;
                $komunikatBledu = 'Błąd 400: Nieprawidłowy identyfikator rekordu do usunięcia.';
            } else {
                $idLiczba = (int)$idPost;
                $stmtIstnieje = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
                $stmtIstnieje->execute([':id' => $idLiczba]);
                $rekordIstniejacy = $stmtIstnieje->fetch();

                if ($rekordIstniejacy === false) {
                    $kodHttp = 404;
                    $komunikatBledu = 'Błąd 404: Podstrona do usunięcia nie istnieje.';
                } elseif ($rekordIstniejacy['alias'] === 'glowna') {
                    $kodHttp = 409;
                    $komunikatBledu = 'Błąd 409: Nie można usunąć strony głównej (glowna).';
                } else {
                    $stmtDel = $pdoAdmin->prepare('DELETE FROM page_list WHERE id = :id');
                    $stmtDel->execute([':id' => $idLiczba]);
                    $_SESSION['flash_sukces'] = 'Podstrona została usunięta.';
                    header('Location: admin.php', true, 303);
                    exit;
                }
            }
        } else {
            $kodHttp = 400;
            $komunikatBledu = 'Błąd 400: Nieznana operacja formularza.';
        }
    }
} catch (Throwable $e) {
    $kodHttp = 500;
    $komunikatBledu = 'Błąd 500: Awaria połączenia z bazą danych w panelu administracyjnym.';

    $katalogLogow = dirname(__DIR__) . '/logs';
    if (!is_dir($katalogLogow)) {
        mkdir($katalogLogow, 0777, true);
    }
    $wpisLogu = '[' . date('Y-m-d H:i:s') . '] Awaria panelu admina: ' . $e->getMessage() . PHP_EOL;
    file_put_contents($katalogLogow . '/error.log', $wpisLogu, FILE_APPEND);
}

$czyZalogowany = (!empty($_SESSION['admin_zalogowany']) and $_SESSION['admin_zalogowany'] === true);
http_response_code($kodHttp);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel administracyjny CMS - v1.6</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="../js/main.js" defer></script>
</head>
<body>

    <header class="top-bar">
        <div class="top-lewa">
            <h1>Panel administracyjny CMS</h1>
            <p>Zarządzanie podstronami sklepu (wersja <strong>v1.6</strong>)</p>
        </div>
        <div class="top-prawa" style="display: flex; gap: 10px; align-items: center;">
            <button type="button" id="theme-toggle">Tryb jasny</button>
            <?php if ($czyZalogowany) { ?>
                <form action="admin.php" method="post" style="margin: 0;">
                    <input type="hidden" name="akcja" value="logout">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit">Wyloguj</button>
                </form>
            <?php } ?>
        </div>
    </header>

    <main>
        <?php if ($komunikatSukcesu !== '') { ?>
            <section class="karta" role="status" style="border-color: #2ecc71;">
                <p><strong><?php echo htmlspecialchars($komunikatSukcesu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            </section>
        <?php } ?>

        <?php if ($komunikatBledu !== '') { ?>
            <section class="karta" role="alert" style="border-color: #ff4444;">
                <p style="color: #ff4444;"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            </section>
        <?php } ?>

        <?php
        if ($kodHttp === 500) {
            echo '<section class="karta"><p><a href="../index.php">Powrót do strony głównej</a></p></section>';
        } elseif (!$czyZalogowany) {
            FormularzLogowania($komunikatLogowania);
        } elseif ($akcjaGet === 'dodaj') {
            DodajNowaPodstrone($daneFormularza);
        } elseif ($akcjaGet === 'edytuj') {
            $idGet = isset($_GET['id']) ? $_GET['id'] : null;
            if (!is_string($idGet) or preg_match('/^[1-9][0-9]*$/', $idGet) !== 1) {
                http_response_code(400);
                echo '<section class="karta" role="alert"><p>Błąd 400: Nieprawidłowy parametr ID.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
            } else {
                $daneDoEdycji = ($_SERVER['REQUEST_METHOD'] === 'POST' and $kodHttp !== 200) ? $daneFormularza : null;
                $znaleziono = EdytujPodstrone($pdoAdmin, (int)$idGet, $daneDoEdycji);
                if (!$znaleziono) {
                    http_response_code(404);
                    echo '<section class="karta" role="alert"><p>Błąd 404: Wybrana podstrona nie istnieje.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
                }
            }
        } elseif ($akcjaGet === 'usun') {
            $idGet = isset($_GET['id']) ? $_GET['id'] : null;
            if (!is_string($idGet) or preg_match('/^[1-9][0-9]*$/', $idGet) !== 1) {
                http_response_code(400);
                echo '<section class="karta" role="alert"><p>Błąd 400: Nieprawidłowy parametr ID.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
            } else {
                $wynikUsun = UsunPodstrone($pdoAdmin, (int)$idGet);
                if ($wynikUsun === '404') {
                    http_response_code(404);
                    echo '<section class="karta" role="alert"><p>Błąd 404: Podstrona nie istnieje.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
                } elseif ($wynikUsun === '409') {
                    http_response_code(409);
                    echo '<section class="karta" role="alert"><p>Błąd 409: Nie można usunąć strony głównej (glowna).</p><p><a href="admin.php">Wróć do listy</a></p></section>';
                }
            }
        } else {
            ListaPodstron($pdoAdmin);
        }
        ?>
    </main>

    <footer>
        <hr>
        <p>Panel CMS | Wersja projektu: <strong>v1.6</strong></p>
    </footer>

</body>
</html>