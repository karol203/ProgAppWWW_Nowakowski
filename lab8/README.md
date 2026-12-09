## Wyniki testów (Laboratorium 8)

| Scenariusz testowy | Oczekiwany wynik | Status |
| --- | --- | --- |
| Wysyłka formularza kontaktowego (UTF-8) | Wiadomość w Mailpit z poprawnym `From`, `To`, `Reply-To`, przekierowanie `303` | Zaliczony |
| Odświeżenie (`F5`) po wysyłce formularza | Brak ponownego wysłania wiadomości (wzorzec PRG) | Zaliczony |
| Próba wysłania formularza przed upływem 30 s | Blokada rate limiting i kod odpowiedzi `429` | Zaliczony |
| Wysyłka przy wyłączonym serwerze Mailpit | Komunikat o niedostępności poczty i kod `503` | Zaliczony |
| Logowanie do panelu (`admin_accounts`) | Weryfikacja `password_verify()`, zapis `session_version`, przekierowanie `303` | Zaliczony |
| Zmiana `session_version` w bazie w trakcie sesji | Natychmiastowe wylogowanie z panelu przy kolejnym żądaniu | Zaliczony |
| Prośba o reset dla nieistniejącego adresu e-mail | Przekierowanie `303` i neutralny komunikat bez wysyłki maila | Zaliczony |
| Reset hasła z linku w Mailpit + ponowne użycie linku | Zmiana hasła, inkrementacja `session_version`, odrzucenie powtórnego linku (`400`) | Zaliczony |