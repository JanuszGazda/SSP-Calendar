# Slackline Events 1.5.7 — dokumentacja

Wersja schematu danych 1 · wydanie z 16 grudnia 2026 r. · interfejs polski

[Instalacja](#instalacja) · [Discord](#discord) · [Kalendarz](#kalendarz) · [ISA](#isa) · [Technologie](#technologie) · [Dane](#dane) · [API](#api) · [Utrzymanie](#utrzymanie) · [Testy](#testy) · [GitHub](#github)

Wtyczka dodaje kalendarz na wybranej podstronie WordPressa. Organizatorzy zgłaszają wydarzenia bez zakładania konta. Moderator decyduje o publikacji na prywatnym kanale Discorda lub w panelu WordPressa. Opcjonalnie odwiedzający może włączyć międzynarodowe wydarzenia ISA.

## Instalacja

1. Wykonaj kopię bazy i plików witryny. Przy pierwszym wdrożeniu użyj kopii testowej z oddzielną aplikacją Discord.
2. Sprawdź WordPress 6.2 lub nowszy, PHP od 7.4 z funkcją `sodium_crypto_sign_verify_detached`, publiczny HTTPS i działające REST API. Wersja minimalna PHP pochodzi z nagłówka wtyczki. Do produkcji wybierz aktualnie wspieraną wersję. Test lokalny wykonano na PHP 8.3.
3. Zezwól hostingowi na połączenia HTTPS do `discord.com` oraz `data.slacklineinternational.org`. Aktualizacja ISA wymaga WP-Cron i połączeń zwrotnych WordPressa lub regularnego uruchamiania jego zadań przez hosting.
4. W panelu wybierz **Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer**. Wskaż ZIP instalacyjny z pojedynczym katalogiem `slackline-events/`. Wybierz **Zainstaluj teraz → Włącz**. Archiwum repozytorium z przycisku „Download ZIP” w GitHubie ma inną strukturę.
5. W **Strony → Dodaj nową** utwórz stronę Kalendarz. W Kadence zalecany jest szeroki układ bez bocznej kolumny. Do bloku **Krótki kod** wklej

```text
[slackline_calendar]
```

6. Opublikuj stronę, np. pod adresem `/kalendarz/`. Sprawdź ją w oknie prywatnym. Kalendarz otwiera aktualny miesiąc w strefie Europe/Warsaw. Na początku może być pusty.
7. Wyłącz buforowanie tras `/wp-json/slpl/v1/*`. Zapora powinna przepuszczać żądania JSON i nagłówki podpisu Discorda. Przy zwykłych odnośnikach WordPress może stosować parametr `?rest_route=`. Korzystaj z adresu wyświetlanego przez wtyczkę.
8. Skonfiguruj Discord i wykonaj [testy odbiorcze](#testy). Do tego czasu nowe wpisy pozostają w kolejce WordPressa.

[Instrukcja zarządzania wtyczkami WordPressa](https://wordpress.org/documentation/article/manage-plugins/)

## Discord

### Przygotowanie bota

1. W [Discord Developer Portal](https://discord.com/developers/applications) utwórz aplikację przeznaczoną dla kalendarza. Użyj oddzielnej aplikacji, jeśli istniejący bot obsługuje już inne interakcje lub ma komendę `/refresh`. Jedna aplikacja używa jednego adresu interakcji.
2. W **General Information** skopiuj **Public Key**. W **Bot** wygeneruj token nowego bota i przechowuj go w menedżerze haseł. Reset tokena unieważnia poprzedni. Klucz publiczny, Application ID, Client Secret i token to różne wartości.
3. W **Installation** ustaw **Guild Install** z zakresami `bot` i `applications.commands`. Za pomocą linku instalacyjnego dodaj aplikację na serwer Slackline Polska.
4. Utwórz prywatny kanał tekstowy, np. `#moderacja-wydarzen`. Udostępnij go moderatorom i botowi. Bot potrzebuje **View Channel** i **Send Messages**. Moderatorzy potrzebują dostępu do kanału i **Use Application Commands**. Uprawnienie Administrator i uprzywilejowane intencje Gateway są zbędne.
5. W ustawieniach użytkownika Discorda włącz **Zaawansowane → Tryb deweloperski**. Skopiuj ID kanału z jego menu. Każda osoba z dostępem do tego kanału może zatwierdzać i odrzucać zgłoszenia, także całe serie. Kontroluj członkostwo na Discordzie.

### Połączenie z WordPressem

W **Ustawienia → Slackline** wprowadź następujące dane. Dostęp wymaga uprawnienia WordPressa `manage_options`.

| Pole | Co wpisać |
|---|---|
| Token bota | Sam token bez słowa Bot. Puste pole przy kolejnym zapisie zachowuje dotychczasowy token |
| Public Key aplikacji | 64 znaki szesnastkowe z General Information |
| ID prywatnego kanału | Numer kanału tekstowego, 16–20 cyfr |

Najpierw zapisz ustawienia. Skopiuj **Interactions Endpoint URL** wyświetlony w panelu. Wklej go w **General Information → Interactions Endpoint URL** w portalu Discorda i zapisz. Dla tej witryny typowy adres to `https://slackline.org.pl/wp-json/slpl/v1/discord`. Discord wysyła podpisany PING, a wtyczka odpowiada komunikatem typu 1.

Wróć do WordPressa i kliknij **Zapisz i zarejestruj /refresh events**. Wtyczka pobierze identyfikator serwera z kanału, odczyta identyfikator aplikacji i utworzy lub zastąpi komendę `/refresh` tej aplikacji na tym serwerze. Po zmianie serwera powtórz rejestrację. Poprzedniej rejestracji wtyczka sama nie usuwa.

### Moderacja i komendy

| Akcja | Skutek |
|---|---|
| Zatwierdź | Publikuje jedno zgłoszenie |
| Odrzuć | Przenosi wpis do kosza zgodnie z konfiguracją WordPressa |
| Zatwierdź serię / Odrzuć serię | Jedna decyzja dla wszystkich wystąpień |
| `/refresh events rok:2027` | Zastępuje import ISA dla całego 2027 roku |
| `/refresh events rok:2027 miesiac:8` | Zastępuje import ISA dla sierpnia 2027 |

Rok jest obowiązkowy (2000–2099), miesiąc opcjonalny (1–12). Parametr Discorda ma nazwę `miesiac` bez polskich znaków. Polecenia działają na skonfigurowanym kanale dla każdego użytkownika z dostępem do kanału i uprawnieniem Use Application Commands. Brak komend edycji, indywidualnych wyjątków serii i automatycznych przypomnień.

```mermaid
sequenceDiagram
    participant U as Organizator
    participant W as WordPress
    participant D as Discord
    participant M as Moderator
    U->>W: POST events
    W->>W: Walidacja i zapis pending
    W->>D: Wiadomość z przyciskami
    W-->>U: Potwierdzenie przyjęcia zgłoszenia
    M->>D: Wybór decyzji
    D->>W: Podpisana interakcja HTTP
    W->>W: Sprawdzenie dostępu i zmiana statusu
    W-->>D: Zaktualizowana treść bez przycisków
```

Wiadomość zawiera tytuł, kategorię, dokładne miejsce, daty, opis i link oraz godziny i rytm serii. Wzmianki są wyłączone. Bot używa Discord REST API v10 bez stałego procesu i może być widoczny jako offline. Kliknięcie przycisku przekazuje identyfikator `slpl_yes_<ID>` lub `slpl_no_<ID>`. Wtyczka sprawdza podpis Ed25519 surowego żądania, odchylenie czasu do 300 sekund, kanał, użytkownika, typ wpisu i status. Blokada wpisu ogranicza równoczesne decyzje. Po decyzji wiadomość zmienia treść i traci przyciski.

**Potwierdzenie w formularzu oznacza zapis w WordPressie.** Przy braku potwierdzenia z Discorda administrator widzi ostrzeżenie w panelu. Wybierz **Wydarzenia Slackline → Oczekujące**, sprawdź wpis i opublikuj go albo przenieś do kosza. Ponowna wysyłka nie jest automatyczna. Po ręcznej edycji rozpatrz wpis w WordPressie, bo przyciski na Discordzie odnoszą się do ID, a wiadomość pokazuje pierwotną treść.

Discord oczekuje pierwszej odpowiedzi w ciągu 3 sekund. Komenda importu zwraca prywatne potwierdzenie odroczone, planuje jednorazowe zadanie WP-Cron i próbuje je uruchomić przy końcu żądania. Zadanie przekazuje wynik przez aktualizację oryginalnej odpowiedzi. Dane zadania wygasają po 14 minutach. Na hostingu z wyłączonym WP-Cron uruchamiaj zadania z harmonogramu serwera, najlepiej co minutę.

Dokumentacja Discorda obejmuje [tworzenie aplikacji](https://docs.discord.com/developers/quick-start/getting-started), [podpisy interakcji](https://docs.discord.com/developers/interactions/overview), [odpowiedzi i limity czasu](https://docs.discord.com/developers/interactions/receiving-and-responding) oraz [komendy aplikacji](https://docs.discord.com/developers/interactions/application-commands).

## Kalendarz

- **Kalendarz / Lista** pokazują ten sam miesiąc. Strzałki zmieniają miesiąc, a Dzisiaj wraca do bieżącego. Tydzień zaczyna się w poniedziałek. Weekend ma szare tło. Lista uwzględnia wydarzenia trwające na przełomie miesięcy.
- **Kliknięcie wydarzenia** otwiera szczegóły. Kliknięcie dnia pokazuje przypisane terminy. Przycisk „Dodaj wydarzenie” znajduje się wyłącznie w nagłówku głównego widoku. Okno zamyka się krzyżykiem, klawiszem Esc lub kliknięciem tła.
- **Miasta** obsługują wyszukiwanie i wielokrotny wybór. Wystarczy zgodność z jednym zaznaczonym miastem. Ranking obejmuje wszystkie lokalne terminy, również spoza widocznego miesiąca. Wielkość liter i nadmiarowe odstępy są pomijane. Remisy rozstrzyga polski porządek alfabetyczny.
- **Kalendarz ISA** jest początkowo wyłączony. Po zaznaczeniu dodaje wydarzenia ISA niezależnie od filtra polskich miast. Wybranie miasta nie ogranicza ISA.
- **Kategorie** mają wspólne kolory w obu widokach. Meeting to zielony, Zawody czerwony, Festiwal fioletowy, Warsztaty żółty. Stare wpisy bez rozpoznanej kategorii otrzymują w widoku Meeting.
- **Dodaj wydarzenie** otwiera publiczny formularz. Nazwa, kategoria, miejscowość i obie daty są obowiązkowe. Dokładne miejsce wydarzenia, opis oraz link są opcjonalne. Domeny bez protokołu otrzymują HTTPS. Poprawność miejscowości i zgodność z zakresem Polski ocenia moderator.
- **Jednorazowe wydarzenie** może obejmować kilka dni. Godzinę można podać w opisie. Daty graniczne są wliczane. Zdarzenie nie może kończyć się w przeszłości.
- **Seria** ma zakres do 366 dni włącznie i godziny tego samego dnia według czasu polskiego. Powtarza się codziennie, co tydzień od daty startu lub w ten sam dzień miesiąca. Miesiące bez wybranego dnia są pomijane. Koniec musi być późniejszy od początku. Przykładowo środowa seria 2–30 czerwca 2027 daje pięć spotkań.
- Po udanym zapisie formularz zamyka się i na cztery sekundy pojawia się zielony komunikat. Po moderacji odśwież stronę, żeby pobrać nowe dane. Widok nie odbiera powiadomień w czasie rzeczywistym.

## ISA

Źródłem jest [publiczne API kalendarza ISA za 2027 rok](https://data.slacklineinternational.org/plugins/calendar/api/?action=events&pageid=3856&gsid=1&refresh=&nc=&start=2027-01-01&end=2028-01-01). Paczka zawiera 12 rekordów pobranych 16 grudnia 2026 r. Zawartość źródła może się zmienić. Nie są potrzebne ciasteczka z przeglądarki.

Przy pierwszej migracji WordPress zapisuje dane początkowe z `isa-2027.json` tylko wtedy, gdy opcja nie istnieje. Aktualizacja wtyczki nie zastępuje importu. Import działa automatycznie i na żądanie z Discorda. Sam checkbox zmienia wyłącznie widoczność.

1. Wtyczka wyznacza początek miesiąca lub roku i wyłączną granicę końcową. Przykładowo sierpień to 1 sierpnia do 1 września. Pobiera JSON jednym żądaniem GET z limitem 45 sekund.
2. Parser wymaga identyfikatora, nazwy i dat. Usuwa HTML z opisów, zachowuje język źródła i lokalizację oraz link z pola htmllink. Dla dat z godzinami dopisuje czas i przesunięcie UTC. Wyłączny koniec przelicza na ostatni dzień wydarzenia.
3. Słowa kluczowe najpierw w tytule, potem w opisie wyznaczają kategorię. Domyślna kategoria to Meeting. Klasyfikacja jest przybliżona. Różne identyfikatory źródłowe pozostają oddzielne, nawet przy podobnych tytułach.
4. Po udanym pobraniu i walidacji następuje jeden zapis nowego zestawu. Wpisy ISA przecinające zakres są zastępowane. Te same ID są scalane. Zdarzenie przekraczające granicę miesiąca jest jednym rekordem. Poprawna pusta tablica usuwa import w danym zakresie. Błąd HTTP lub parsowania zachowuje poprzednie dane. Lokalne wpisy pozostają oddzielne.
5. Wynik zawiera liczbę zaimportowanych wpisów lub informację o błędzie. Wynik ręcznego odświeżenia jest prywatny.

## Technologie

| Warstwa | Technologia i odpowiedzialność |
|---|---|
| Serwer | PHP 7.4+, WordPress 6.2+, przestrzeń nazw SlackPL, shortcode, akcje, REST API, HTTP API, opcje, transients i WP-Cron |
| Dane | Baza istniejącej witryny WordPress, zwykle MySQL lub MariaDB. Dostęp przez funkcje WordPressa bez własnych tabel i dodatkowych haseł |
| Interfejs | HTML, natywny dialog, JavaScript, Fetch, FormData, Intl, CSS z zapytaniami kontenerowymi. Wymaga współczesnej przeglądarki z JavaScript |
| Kalendarz | FullCalendar Standard 6.1.19 w wariancie globalnym, polska lokalizacja, siatka DayGrid i własna lista |
| Typografia | Sora Variable 100–800, pliki WOFF2 Latin i Latin Extended z @fontsource-variable/sora 5.3.1 |
| Integracje | Discord API v10, interakcje HTTP, Ed25519 przez Sodium, zewnętrzne API ISA zwracające JSON |
| Narzędzia | Python 3.9+ do pakowania i podglądu. Opcjonalnie Node.js i WordPress Playground do lokalnych testów. Na hostingu nie trzeba uruchamiać Node.js ani Pythona |

### Pliki i odpowiedzialność

| Ścieżka w repozytorium | Rola |
|---|---|
| [slackline-events/slackline-events.php](slackline-events/slackline-events.php) | Start wtyczki, migracja, rejestracja wpisów, panel ustawień, REST, obsługa moderacji |
| [slackline-events/isa.php](slackline-events/isa.php) | Parser, klasyfikacja, synchronizacja, rejestracja komendy Discord i zadanie WP-Cron |
| [slackline-events/isa-2027.json](slackline-events/isa-2027.json) | Dane początkowe ISA |
| [slackline-events/app.js](slackline-events/app.js) | Formularz, okna, rozwijanie serii, filtry, lista i konfiguracja FullCalendar |
| [slackline-events/style.css](slackline-events/style.css) | Układ responsywny, kontrolki i czcionki. Paleta kategorii znajduje się w obiekcie colors w app.js |
| calendar.js, pl.js, *.woff2 | Lokalne zależności przeglądarki, bez żądań do CDN |
| [tools/package.py](tools/package.py) | Budowa archiwum z jawnie wskazanych plików produkcyjnych |
| [tools/preview.py](tools/preview.py), [preview/isa.json](preview/isa.json) | Przykładowe wpisy, kopia przetworzonych danych ISA i generator samodzielnego HTML |
| [tools/blueprint.json](tools/blueprint.json) | Aktywacja wtyczki oraz utworzenie strony w izolowanym WordPress Playground |

## Dane

Prefiks tabel zależy od konfiguracji witryny. Przykłady z wp_ zastąp rzeczywistym prefiksem. Wtyczka korzysta z bieżącej witryny i nie potrzebuje odrębnego połączenia SQL.

### Lokalne zgłoszenia

WordPress rejestruje typ wpisu `slpl_event` z panelem administracyjnym i wyłączonym standardowym tworzeniem wpisów w panelu. Nowe wydarzenie powstaje w formularzu. Dostęp do ustawień wymaga manage_options, zarządzanie wpisami korzysta z uprawnień WordPressa do wpisów. Lista moderatorów Discord nie nadaje uprawnień WordPressa.

| Pole | Miejsce i format |
|---|---|
| ID | wp_posts.ID, publiczny identyfikator local:ID |
| title i description | post_title do 90 znaków, post_content do 600 znaków w formularzu |
| post_status | pending po zgłoszeniu, publish po zatwierdzeniu, trash po odrzuceniu przy włączonym koszu |
| city | wp_postmeta, do 60 znaków, tylko filtr miejscowości |
| venue | wp_postmeta, do 200 znaków, dokładne miejsce z miejscowością |
| kind | Meeting, Zawody, Festiwal albo Warsztaty |
| start i finish | YYYY-MM-DD, włącznie z ostatnim dniem |
| link | Opcjonalny URL, do 250 znaków na wejściu, HTTPS |
| repeat | Puste dla jednorazowego wydarzenia albo day, week, month |
| begin i until | HH:MM w czasie polskim, oba wymagane dla serii, oba puste dla całodniowych |
| _slpl_failed | Wartość 1 przy braku potwierdzenia wysyłki do Discorda |

Jeden wpis przechowuje całą serię. Funkcja expand w app.js wylicza terminy na urządzeniu odwiedzającego. Zmiana wpisu wpływa na całą serię. Dla FullCalendar kod dodaje jeden dzień do ostatniej wliczanej daty. Flaga isa=false powstaje przy serializacji lokalnego wpisu i nie pochodzi od zgłaszającego.

### Opcje i dane tymczasowe

| Klucz | Przeznaczenie |
|---|---|
| slpl_schema_version | Wersja struktury danych, obecnie 1 |
| slpl_isa_rows | Tablica importów indeksowana kluczem isa:ID. Każdy element ma isa=true, id, title, kind, city, venue, start, finish, description i link |
| slpl_config | Tablica token, key, channel. Token jest przechowywany w bazie bez dodatkowego szyfrowania aplikacyjnego |
| slpl_lock_ID, slpl_isa_write | Krótkotrwałe blokady decyzji i zapisu ISA, zwalniane w finally |
| slpl_job_ID | Transient z zakresem, ID aplikacji i tokenem interakcji. Czas życia 840 sekund |
| slpl_ + skrót adresu IP | Transient limitu zgłoszeń. Czas życia 600 sekund od ostatniego przyjęcia |

Opcje są zapisywane przez WordPress w wp_options. Transients mogą również trafić do zewnętrznej pamięci obiektowej. Do odczytu stosuj get_option, get_post_meta i get_posts. Unikaj ręcznej zmiany serializowanych tablic w SQL. Nie udostępniaj kopii bazy ani tokenów w Git.

## API

Prefiks tras to `slpl/v1`. WordPress generuje pełne adresy funkcją rest_url. Wtyczka ładuje własne zasoby przy renderowaniu shortcode. Kadence odpowiada za otoczenie podstrony, a logika aplikacji pozostaje we wtyczce.

| Metoda i ścieżka | Dostęp i odpowiedź |
|---|---|
| GET /wp-json/slpl/v1/events | Publiczna tablica wszystkich opublikowanych lokalnych wpisów bez hasła oraz importów ISA. Bez paginacji, Cache-Control no-store |
| POST /wp-json/slpl/v1/events | Publiczny JSON, tworzy wpis oczekujący. Sukces HTTP 200 z obiektem ok równym true |
| POST /wp-json/slpl/v1/discord | Żądania podpisane przez Discord. Obsługa PING, APPLICATION_COMMAND i MESSAGE_COMPONENT |

Przykładowe ciało zgłoszenia serii

```json
{
  "title": "Parkowanie",
  "city": "Warszawa",
  "venue": "Park Skaryszewski, Warszawa",
  "kind": "Meeting",
  "start": "2027-06-02",
  "finish": "2027-06-30",
  "repeat": "week",
  "begin": "17:30",
  "until": "20:00",
  "description": "Spotkanie przy wejściu do parku.",
  "link": "",
  "website": ""
}
```

Dla wydarzenia jednorazowego pomiń repeat. Podaj begin i until dla dat start i finish lub pomiń oba dla wydarzenia całodniowego. Pole website służy wykrywaniu automatycznych zgłoszeń i musi być puste lub pominięte. Serwer odrzuca błędne wartości kodem 400, niewłaściwy podpis Discorda kodem 401, przekroczenie limitu kodem 429 i nieudany zapis kodem 500. Komunikat błędu WordPressa znajduje się w polu message. Odmowa decyzji moderatora jest prywatną odpowiedzią Discorda.

Publiczny odczyt można sprawdzić w przeglądarce pod adresem witryny z końcówką `/wp-json/slpl/v1/events`. Interfejs pobiera cały zbiór, a filtrowanie odbywa się w przeglądarce. Wyłączenie checkboxa ISA ukrywa wydarzenia tylko w interfejsie.

## Utrzymanie

### Aktualizacja bez utraty wydarzeń

1. Wykonaj kopię bazy i zachowaj poprzedni ZIP. Na kopii testowej zanotuj liczbę opublikowanych i oczekujących wpisów oraz zawartość ISA.
2. Zachowaj katalog slackline-events i główny plik slackline-events.php. Podnieś wersję nagłówka i wersje zmienionych zasobów CSS/JS w wywołaniach wp_enqueue_style oraz wp_enqueue_script.
3. Dla zmian struktury dodaj w upgrade_storage kolejną migrację. Zaktualizuj warunek wczesnego wyjścia. Operacja powinna bezpiecznie znosić powtórzenie i podnosić numer schematu dopiero po powodzeniu. Nie nadpisuj istniejących opcji ani opublikowanych wpisów danymi startowymi.
4. Zbuduj ZIP i wybierz zastąpienie istniejącej wtyczki w panelu. Migracja działa przy aktywacji oraz podczas init, więc obejmuje też aktualizację aktywnej wersji. Zachowaj bazę, prefiks i tę samą witrynę.
5. Wyczyść cache, powtórz testy, porównaj dane oraz sprawdź konfigurację. Przy zmianie definicji komendy zarejestruj ją ponownie.
6. Przy awarii wróć do poprzedniego ZIP-a, o ile obsługuje bieżący schemat. Jeśli migracja jest niezgodna wstecz, przed odtworzeniem kopii zabezpiecz nowe zgłoszenia i uzgodnij ich przeniesienie.

Kod 1.5.7 nie kasuje danych ani konfiguracji przy dezaktywacji i usunięciu plików. Po wyłączeniu znika obsługa shortcode, API, bota i menu. Inna wtyczka może korzystać z tych danych, jeżeli obsłuży opisane klucze i typ wpisu. Przy trwałym wycofaniu integracji unieważnij token w Discordzie, usuń konfigurację slpl_config i wyrejestruj komendę. Kosz podlega ustawieniom usuwania WordPressa.

### Bezpieczeństwo i prywatność

Formularz działa bez logowania i CAPTCHA. Obowiązuje podstawowy limit 5 przyjętych zgłoszeń na adres IP, wygasający po 10 minutach od ostatniego przyjęcia. Przy reverse proxy zweryfikuj, jaki adres trafia do REMOTE_ADDR. Wspólny adres może powodować wspólny limit. Przy większym ruchu rozważ dodatkowe ograniczenie liczby żądań na hostingu.

Treść zgłoszenia przed publikacją trafia na prywatny kanał Discorda. Po akceptacji jest publiczna. Uwzględnij ten przepływ w informacji dla użytkowników. Sprawdzaj linki i treści przed zatwierdzeniem. Chroń bazę, kopie zapasowe, logi oraz dostęp administracyjny. Po ujawnieniu tokena wygeneruj nowy i zapisz go w ustawieniach. Nie umieszczaj tokenów w kodzie, zgłoszeniach GitHub ani przykładach.

### Rozwiązywanie problemów

| Objaw | Co sprawdzić |
|---|---|
| Widać sam shortcode | Aktywacja, pisownia, blok Krótki kod, cache strony |
| Pusta siatka | Miesiąc, filtr miast, status publish, przełącznik ISA i odpowiedź GET events |
| Błąd pobierania | Czy REST zwraca JSON, a nie stronę logowania, przekierowanie lub błąd zapory |
| Discord odrzuca adres | HTTPS, Public Key tej aplikacji, Sodium, zegar serwera, zachowanie surowego ciała POST i nagłówków podpisu. Zwykłe wejście GET nie testuje interakcji |
| Wiadomość nie przychodzi | Kolejka WordPressa, token, ID kanału, uprawnienia bota i wychodzący HTTPS |
| Przycisk odmawia decyzji | Dostęp do kanału, właściwy kanał i aktualny status wpisu |
| Brak komendy | Instalacja na właściwym serwerze, zakres applications.commands, rejestracja w ustawieniach i uprawnienia kanału |
| Aktualizacja ISA czeka | WP-Cron, połączenia zwrotne i dostęp do źródła. Sprawdź dane przed powtórzeniem komendy |
| Powtarzająca się blokada | Po awarii sprawdź, czy proces zakończył się i czy pozostał klucz blokady. Przed ręczną korektą wykonaj kopię |

## Testy

### Lokalny WordPress

Z głównego katalogu repozytorium w macOS lub Linux, przy dostępnym Node.js z npm i dostępie do sieci, uruchom poniższe polecenie w osobnym środowisku testowym.

```sh
npx @wp-playground/cli server --mount "$PWD/slackline-events:/wordpress/wp-content/plugins/slackline-events" --blueprint tools/blueprint.json --port 9485
```

Otwórz http://127.0.0.1:9485/kalendarz/ lub wybierz stronę Kalendarz w menu. Port musi być wolny. Zatrzymaj serwer przez Ctrl+C. Środowisko testowe może być tymczasowe. Lokalny adres nie jest osiągalny dla serwerów Discorda.

### Lista odbiorcza przed publikacją

- [ ] Otwórz kalendarz bez logowania na komputerze i telefonie. Sprawdź miesiące, Dzisiaj, listę, szczegóły i zamykanie okna.
- [ ] Przejdź między polami myszą. Sprawdź pustą nazwę, datę końcową przed startem i skrócony adres strony.
- [ ] Wyślij poprawny wpis. Potwierdź komunikat, status oczekujący i brak wpisu w publicznym API.
- [ ] Na prywatnym kanale zaakceptuj wpis. Po odświeżeniu powinien pojawić się w obu widokach. Odrzuć drugi wpis i sprawdź kosz.
- [ ] Sprawdź decyzję i komendę ISA użytkownika kanału oraz odmowę komendy z innego kanału.
- [ ] Zatwierdź serię i sprawdź liczbę terminów. Sprawdź powtarzanie od 31. dnia oraz wybór kilku miast.
- [ ] Włącz ISA i sprawdź sierpień 2027. W początkowej kopii są cztery wpisy. Miasta ISA nie powinny trafić do filtra.
- [ ] Na kopii testowej wywołaj obie komendy. Sprawdź wynik, brak duplikatów i zachowanie danych lokalnych. Odświeżenie zastępuje import.
- [ ] Po aktualizacji i ponownej aktywacji sprawdź dane, ustawienia i obsługę shortcode.

### Zakres weryfikacji wydania

Kod rozpakowany z ZIP-a aktywowano lokalnie w WordPress Playground z PHP 8.3. Sprawdzono stronę shortcode, 12 wpisów ISA oraz przyjęcie serii bez publikowania jej w GET. W osobnej instancji sprawdzono zachowanie danych po dezaktywacji i reaktywacji. Podgląd HTML symuluje zatwierdzenie, używa czerwca 2027 i resetuje dane po przeładowaniu. Testy na docelowym Kadence, rzeczywistym hostingu i serwerze Discord pozostają do wykonania.

## GitHub

Otwórz terminal w katalogu zawierającym README.md. Poniższe polecenia tworzą paczkę produkcyjną i samodzielny podgląd. Oba skrypty korzystają ze standardowej biblioteki Pythona.

```sh
python3 tools/package.py
python3 tools/preview.py
```

Pierwszy skrypt zapisuje dist/slackline-events-1.5.7.zip według wersji w nagłówku PHP. Po dodaniu nowego pliku produkcyjnego dopisz go do listy files. Drugi zapisuje preview/index.html. Po zmianie danych ISA odśwież preview/isa.json z publicznego GET events, zachowując tylko rekordy z isa=true. Generator podglądu podmienia deklaracje demo i today w app.js, więc po ich zmianie sprawdź podgląd.

Repozytorium zawiera .gitignore. Wygenerowane pliki wynikowe są pomijane. Do wydania GitHub Release dołącz ZIP z dist. Poniższy przykład zakłada puste repozytorium zdalne i brak skonfigurowanego origin. Zastąp TWOJ_LOGIN nazwą użytkownika lub organizacji. Jeśli pracujesz z kopią bez katalogu .git, najpierw wykonaj git init -b main.

```sh
git status --short
git add README.md documentation.md LICENSE .gitignore slackline-events tools preview/isa.json
git diff --cached --stat
git commit -m "Slackline Events 1.5.7"
git remote add origin https://github.com/TWOJ_LOGIN/slackline-calendar.git
git push -u origin main
```

Przed opublikowaniem sprawdź widoczność repozytorium i zakres udostępnianych treści. Do repozytorium nie kopiuj instalacji WordPressa, bazy ani konfiguracji bota.

### Licencje i pochodzenie

Kod wtyczki deklaruje GPL-2.0-or-later. [LICENSE](LICENSE) zawiera tekst GPL v2. [FullCalendar 6.1.19](https://www.npmjs.com/package/fullcalendar/v/6.1.19) i polska lokalizacja z @fullcalendar/core 6.1.19 są dołączone w postaci dystrybucyjnej na [licencji MIT](slackline-events/FullCalendar-LICENSE.md). Font [Sora](https://github.com/sora-xor/sora-font) ma [licencję SIL OFL 1.1](slackline-events/Sora-LICENSE.txt). Treści wydarzeń ISA pochodzą od organizatorów. Licencja kodu nie określa praw do tych materiałów. Przed publiczną redystrybucją sprawdź warunki źródła, w tym dla opisów i danych kontaktowych.

## Automatyczna synchronizacja od wersji 1.4.2

Pierwszego dnia miesiąca o 03:00 w strefie Europe/Warsaw WP-Cron odświeża
bieżący i kolejny rok jednym zapytaniem do ISA, niezależnie od Discorda.
Na stronie bez ruchu wykonanie może nastąpić później, przy pierwszym uruchomieniu
WP-Cron. Przy wymaganej punktualności ustaw cykliczne wywołanie WP-Cron na hostingu.
Hook slpl_monthly_isa wyznacza kolejny termin według kalendarza. Wyłączenie wtyczki
usuwa zadanie. Ustawienia → Slackline pokazują termin i ostatni automatyczny wynik
(opcja slpl_monthly_result). Po błędzie można ręcznie odświeżyć każdy rok osobno.
Wcześniejsza lista mods jest ignorowana i znika przy zapisie ustawień.

### Diagnostyka Discorda

W Ustawienia → Slackline sprawdź czas poprawnego PING i ostatniej odmowy. Oba komunikaty wygasają po godzinie. Podpisy i treść żądań nie są przechowywane w diagnostyce.


## Dodawanie terminu do prywatnego kalendarza

W szczegółach w obu widokach Google otwiera formularz zapisu, a Apple otwiera adres WordPressa z parametrami slpl_ics (ID) i slpl_day (data terminu). Serwer zwraca jedno opublikowane wydarzenie jako text/calendar z Content-Disposition inline. Przeglądarka decyduje o podglądzie lub pobraniu. Podgląd HTML bez WordPressa korzysta z lokalnego pliku Blob. Użytkownik potwierdza zapis w swojej aplikacji. Kopia obejmuje tylko wybrany termin i nie synchronizuje późniejszych zmian. Wtyczka nie przechowuje tokenów użytkowników.

Podaj pełny adres w polu „Dokładne miejsce wydarzenia”. Lista, szczegóły, wiadomość moderacyjna i lokalizacja w obu eksportach korzystają z venue. Starsze wpisy lokalne bez tego pola działają bez migracji i mają pustą lokalizację. Starsze importy ISA korzystają z oryginalnego miejsca zapisanego wcześniej w city.

Lokalne wydarzenia używają czasu Europe/Warsaw. Importy ISA mogą zawierać startsAt i endsAt ze strefą czasową. Terminy bez godzin są całodniowe. Dla nich koniec w eksporcie jest wyłączny, więc przypada dzień po ostatnim dniu wydarzenia. Testy można uruchomić poleceniem `node tools/test-export.mjs`.


## Próby połączenia z WordPressem

Od wersji 1.5.5 panel diagnostyczny pokazuje po cztery ostatnie próby w trzech grupach. Każda grupa wygasa godzinę po ostatnim wpisie. Rejestracja zaczyna się przy ładowaniu wtyczki i zapisuje wynik przy zamykaniu WordPressa. Czas UTC, metoda, typ adresu, kategoria User-Agent, obecność nagłówków, ewentualny Ray ID, etap, status PHP i czas wykonania służą do porównania z logiem serwera. Nie zapisujemy treści, podpisu ani tokena. Brak wpisu nie wyklucza przerwania procesu przed zapisem. HTTP 200 w PHP nie gwarantuje dostarczenia odpowiedzi do Discorda.

## WordPress → Discord

Administrator może sprawdzić zapisany token i dostęp do kanału przez GET users/@me oraz GET channels/{id}. Test nie wysyła wiadomości. Wynik ostatniej rzeczywistej próby publikacji jest widoczny przez godzinę. Panel nie pokazuje treści odpowiedzi ani tokena.

Test odczytuje także GET /applications/@me i porównuje verify_key i interactions_endpoint_url z ustawieniami WordPressa. Brak pola w odpowiedzi nie rozstrzyga, czy adres zapisano. Test nie zmienia konfiguracji Discorda ani nie potwierdza dostarczenia interakcji.
