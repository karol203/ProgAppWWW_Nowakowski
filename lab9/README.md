# Sklep komputerowy CMS v1.8

Aplikacja WWW i CMS w PHP 8.x z panelem administracyjnym, formularzem kontaktowym, resetem hasla oraz katalogiem produktow opartym na sesji.

## Wymagania

- XAMPP na Windows z Apache i MariaDB
- PHP 8.x
- Mailpit na porcie 1025, panel WWW pod adresem `http://127.0.0.1:8025`
- Baza danych `moja_strona_lab9`

## Uruchomienie lokalne

1. Umiesc projekt w katalogu `C:\xampp\htdocs\lab9`.
2. Uruchom uslugi Apache i MySQL w panelu XAMPP.
3. Uruchom Mailpit:
   ```powershell
   $mailpit = Get-ChildItem -Path C:\ -Filter "mailpit.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty FullName
   & $mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
   ```
4. Skonfiguruj lokalne pliki `cfg.php`, `cfg_auth.php`, `cfg_mail.php` oraz `admin/cfg_admin.php`. Nie dodawaj ich do repozytorium Git.
5. Otworz `http://localhost/lab9` w przegladarce.

## Architektura i bezpieczenstwo

- Kod zgodny ze standardem PSR-12 i spojnym nazewnictwem zmiennych.
- Ochrona CSRF w formularzu kontaktowym, panelu administratora i resecie hasla.
- Bezpieczne parametry ciasteczek sesji: `httponly` i `samesite=Lax`.
- Wysylka poczty przez SMTP przy uzyciu PHPMailer i Mailpit.
- Walidacja danych po stronie serwera oraz kody odpowiedzi HTTP: 200, 303, 400, 403, 404, 500, 503.
- Sanityzacja tresci HTML w panelu CMS przy uzyciu HTML Purifier.

## Wynik zapytania EXPLAIN

```sql
EXPLAIN SELECT id, alias, page_title, page_content FROM page_list WHERE alias = 'filmy' AND status = 1 LIMIT 1;
```

- `type`: `const`
- `possible_keys`: `uq_page_list_alias`
- `key`: `uq_page_list_alias`
- `key_len`: `82`
- `rows`: `1`

## Scenariusze testowe

| Test | Oczekiwany rezultat | Status |
| :--- | :--- | :---: |
| Widoki `glowna`, `filmy`, `lab4.php` i nieznany alias | Poprawne renderowanie; dla `?idp=nieistnieje` kod HTTP 404 | ✅ |
| Katalog PHP `lab4.php`, ilosc powyzej stanu | Kod HTTP 400, zachowanie poprzedniego wyboru w sesji | ✅ |
| Panel CMS, edycja szkicu i publikacja | Zapis w bazie, widocznosc w menu zgodna ze statusem 0 lub 1 | ✅ |
| Panel CMS, edycja z `id=0` | Kod HTTP 400 | ✅ |
| Formularz kontaktowy `?idp=kontakt` | Przekierowanie 303, wiadomosc widoczna w Mailpit | ✅ |
| Formularz kontaktowy bez dzialajacego Mailpit | Kod HTTP 503 | ✅ |
| Reset hasla `reset_hasla.php` | Link w Mailpit, zmiana hasla, ponowne uzycie linku zwraca 400 | ✅ |