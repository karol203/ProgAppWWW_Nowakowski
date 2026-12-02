# Sklep z akcesoriami komputerowymi - Laboratorium 7 Część 2 (PHP i panel administracyjny CMS)

## 1. Instrukcja uruchomienia i odtworzenia środowiska
1. Uruchom usługi **Apache** oraz **MySQL** w panelu sterowania **XAMPP**.
2. Umieść katalog projektu w `htdocs/lab7` (np. `C:\xampp\htdocs\lab7`).
3. Otwórz terminal w katalogu `lab7` i zainstaluj zależności PHP (`ezyang/htmlpurifier`) za pomocą menedżera **Composer**:

       composer install

   *(Katalog `vendor/` jest wykluczony z repozytorium w `.gitignore` i odtwarzany lokalnie na podstawie plików `composer.json` oraz `composer.lock`).*
4. Otwórz `http://localhost/phpmyadmin/`, przejdź do zakładki **Import** (lub **SQL**) i wykonaj kolejno:
   * `sql/schema.sql` – tworzy bazę `moja_strona` oraz tabelę `page_list` z kodowaniem `utf8mb4` i unikalnym indeksem na kolumnie `alias`.
   * `sql/seed.sql` – wstawia 4 opublikowane podstrony (`status = 1`: `glowna`, `produkt`, `kontakt`, `filmy`) oraz 1 szkic (`status = 0`: `regulamin`).
5. W phpMyAdmin utwórz dwa konta użytkowników bazy danych o rozdzielonych uprawnieniach:
   * `cms_reader`@`localhost` – wyłącznie uprawnienie **SELECT** do tabeli `moja_strona.page_list` (widok publiczny sklepu).
   * `cms_admin`@`localhost` – uprawnienia **SELECT, INSERT, UPDATE, DELETE** do tabeli `moja_strona.page_list` (panel administracyjny).
6. Skopiuj pliki przykładowe konfiguracji i uzupełnij je lokalnymi danymi dostępowymi (oba pliki docelowe oraz katalog `logs/` są wykluczone w `.gitignore`):
   * `cfg.example.php` -> `cfg.php` (dane konta `cms_reader`).
   * `admin/cfg_admin.example.php` -> `admin/cfg_admin.php` (dane konta `cms_admin`, login administratora oraz skrót hasła wygenerowany funkcją `password_hash(..., PASSWORD_DEFAULT)`).
7. Wejścia aplikacji (wersja projektu `v1.6`):
   * Strona główna i podstrony CMS: `http://localhost/lab7/index.php`
   * Panel administracyjny CMS: `http://localhost/lab7/admin/admin.php`
   * Katalog produktów (sesja/GET/POST): `http://localhost/lab7/lab4.php`
   * Endpoint AJAX: `http://localhost/lab7/status.php`

## 2. Pseudokod obsługi zapisu i sprawdzania uprawnień w panelu CMS
1. Przed wysłaniem jakiegokolwiek kodu HTML skonfiguruj parametry ciasteczka sesyjnego (`HttpOnly`, `SameSite=Lax`, `Secure` przy połączeniu HTTPS) i wywołaj `session_start()`.
2. Jeśli w sesji brakuje klucza `$_SESSION['csrf_admin']`, wygeneruj losowy token 32-bajtowy za pomocą `bin2hex(random_bytes(32))`.
3. Dla każdego żądania `POST` w pierwszej kolejności zweryfikuj token CSRF funkcją `hash_equals($_SESSION['csrf_admin'], $_POST['csrf_token'])`:
   * Brak lub niezgodność tokenu -> przerwij wykonanie z kodem HTTP **403** bez modyfikacji bazy.
4. Obsługa logowania (`POST` z `akcja = 'login'`):
   * Sprawdź typ tekstowy pól `login` i `haslo` oraz zweryfikuj poświadczenia funkcją `password_verify()`.
   * Błędne dane -> wyświetl ponownie `FormularzLogowania()` z komunikatem *„Nieprawidłowy login lub hasło”*.
   * Poprawne dane -> wywołaj `session_regenerate_id(true)`, ustaw flagę `$_SESSION['admin_zalogowany'] = true`, wygeneruj nowy token CSRF i wykonaj przekierowanie **303 See Other** (wzorzec PRG).
5. **Weryfikacja uprawnień (`$_SESSION['admin_zalogowany'] === true`):**
   * Niezalogowane żądanie `POST` (dodanie, edycja, usunięcie, wylogowanie) -> przerwij z kodem HTTP **403** przed połączeniem z operacjami zapisu.
   * Niezalogowane żądanie `GET` -> wyświetl wyłącznie `FormularzLogowania()` i zakończ skrypt.
6. Wylogowanie (`POST` z `akcja = 'logout'`):
   * Usuń z `$_SESSION` wyłącznie flagę `admin_zalogowany` oraz token `csrf_admin`, zachowując w sesji wybór produktu z `lab4.php`, odnów identyfikator sesji i przekieruj kodem **303**.
7. Operacje zapisu (`dodaj`, `edytuj`, `usun`):
   * Zweryfikuj na serwerze typy i granice danych (liczba całkowita `id > 0`, tytuł 1–255 znaków, alias `^[a-z0-9-]{1,20}$`, treść po oczyszczeniu 1–60 000 bajtów, status `0` lub `1`) -> błąd zwraca HTTP **400**.
   * Przy edycji i usunięciu sprawdź istnienie rekordu w bazie -> brak rekordu zwraca HTTP **404**.
   * Zablokuj wyłączenie (`status = 0`) lub usunięcie strony o aliasie `glowna` oraz próbę dodania duplikatu aliasu -> naruszenie zwraca HTTP **409**.
   * Oczyść treść HTML biblioteką **HTML Purifier** (dozwolone elementy strukturalne, klasy, atrybuty `id` oraz bezpieczne `<iframe>` z domeny `youtube.com/embed/`).
   * Wykonaj parametryzowane zapytanie PDO (`INSERT`, `UPDATE ... WHERE id = :id` lub `DELETE ... WHERE id = :id`) i zakończ przekierowaniem **303 See Other**.
8. W przypadku wyjątku połączenia lub zapytania (`Throwable`) zapisz szczegóły techniczne do lokalnego pliku `logs/error.log`, ustaw kod HTTP **500** i wyświetl ogólny komunikat błędu.

## 3. Wyniki prób testowych

| Próba | Kroki testowe | Wynik oczekiwany | Wynik rzeczywisty |
| :--- | :--- | :--- | :--- |
| **Dostęp do panelu** | Otwarcie `admin/admin.php` bez logowania oraz wysłanie bezpośredniego żądania `POST` (dodanie/edycja/usunięcie) bez aktywnej sesji. | Bez logowania widoczny jest wyłącznie formularz logowania, a nie lista podstron. Niezalogowany `POST` zwraca kod HTTP 403; baza pozostaje bez zmian. | Zgodnie z oczekiwaniami. Niezalogowane wejście GET wyświetliło formularz logowania, a próba bezpośredniego POST została odrzucona kodem 403 bez zmian w tabeli `page_list`. |
| **Logowanie i sesja** | Próba logowania błędnym hasłem, poprawne logowanie ze sprawdzeniem `PHPSESSID`, a następnie wylogowanie przez `POST` i sprawdzenie `lab4.php`. | Błędne hasło ponownie wyświetla formularz bez ustawienia flagi. Poprawne logowanie zmienia ID sesji i otwiera panel. Wylogowanie blokuje zapis, zachowując wybór w katalogu `lab4.php`. | Zgodnie z oczekiwaniami. `session_regenerate_id(true)` zmieniło identyfikator sesji po zalogowaniu, a wylogowanie usunęło dostęp do panelu przy zachowaniu wyboru produktu w `lab4.php`. |
| **Dodanie i publikacja** | Dodanie nowej podstrony jako szkic (`status = 0`), zmiana na opublikowaną (`status = 1`) oraz próba dodania rekordu z istniejącym aliasem. | Szkic nie pojawia się w menu ani pod adresem publicznym (HTTP 404). Po publikacji pojawia się w menu i działa (HTTP 200). Powtórzony alias zwraca HTTP 409 bez dodania rekordu. | Zgodnie z oczekiwaniami. Szkic był widoczny tylko w panelu, po publikacji pojawił się w nawigacji sklepu, a próba zapisu powtórzonego aliasu zwróciła kod HTTP 409. |
| **Edycja i odświeżenie** | Edycja tytułu i treści istniejącej podstrony, odświeżenie strony (`F5`) po zapisie oraz zapis formularza bez wprowadzania zmian. | Identyfikator `id` i `alias` pozostają niezmienne. W zakładce Network widać `POST 303`, a następnie `GET 200`; `F5` nie ponawia zapisu. Zapis bez zmian również kończy się sukcesem. | Zgodnie z oczekiwaniami. Zastosowany wzorzec PRG (303 -> 200) zapobiegł ponownemu wysłaniu formularza przy odświeżeniu, a zapis bez modyfikacji treści zakończył się komunikatem sukcesu. |
| **Usuwanie i strona główna** | Wywołanie widoku usuwania metodą `GET`, kliknięcie „Anuluj”, potwierdzone usunięcie testowej podstrony przez `POST` oraz próba usunięcia/wyłączenia strony `glowna`. | `GET` oraz anulowanie nie usuwają rekordu. Potwierdzony `POST` usuwa wyłącznie wskazany rekord. Próba usunięcia lub ustawienia `status = 0` dla `glowna` zwraca HTTP 409. | Zgodnie z oczekiwaniami. Usunięcie nastąpiło wyłącznie po potwierdzeniu formularzem POST, natomiast próba usunięcia lub wyłączenia rekordu `glowna` została zablokowana kodem HTTP 409. |
| **Walidacja i token CSRF** | Wysłanie formularza z pustym tytułem, `id = 0`, tablicą `id[]`, niepoprawnym aliasem, nieistniejącym dodatnim `id` oraz bez lub ze zmienionym tokenem CSRF. | Błędne dane wejściowe zwracają HTTP 400, nieistniejące `id` daje HTTP 404, a brak lub niezgodność tokenu CSRF zwraca HTTP 403. Dane w bazie nie ulegają zmianie. | Zgodnie z oczekiwaniami. W panelu Network zarejestrowano odpowiednie kody odpowiedzi 400, 404 oraz 403, a żadne nieprawidłowe żądanie nie zmodyfikowało bazy danych. |
| **Treść HTML i stare funkcje** | Zapisanie treści zawierającej `<script>`, atrybut `onclick` i `</textarea>`, a następnie weryfikacja polskich znaków, 3 filmów, AJAX (`status.php`) i katalogu `lab4.php`. | Niebezpieczny kod zostaje oczyszczony przez HTML Purifier i nie wykonuje się w panelu ani w sklepie. Polskie znaki, osadzone filmy, AJAX i sesja `lab4.php` działają poprawnie. | Zgodnie z oczekiwaniami. HTML Purifier usunął znaczniki `<script>` i atrybuty zdarzeń, zachowując polskie znaki `utf8mb4`, 3 filmy z YouTube oraz działanie skryptów AJAX i sesji. |
| **Awaria połączenia panelu** | Tymczasowe ustawienie błędnego portu MySQL (np. `3307`) w `admin/cfg_admin.php` i próba otwarcia panelu przy jednoczesnym sprawdzeniu sklepu publicznego (`index.php`). | Panel administracyjny zwraca kod HTTP 500 bez ujawniania szczegółów technicznych (zapis tylko w `logs/error.log`), a publiczny odczyt przez `cfg.php` działa nadal. | Zgodnie z oczekiwaniami. Panel zwrócił status 500 z ogólnym komunikatem błędu, szczegóły trafiły do `logs/error.log`, a publiczny sklep działał nieprzerwanie. |