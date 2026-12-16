# Slackline Events 1.5.6

Polski kalendarz wydarzeń slackline dla WordPressa. Obsługuje serie spotkań, moderację na Discordzie i opcjonalne wydarzenia International Slackline Association.

**[Dokumentacja i wdrożenie](documentation.md)** · [Kod wtyczki](slackline-events/) · [Licencja](LICENSE)

## Szybki start

Z katalogu głównego projektu wykonaj kolejno

```sh
python3 tools/package.py
python3 tools/preview.py
```

- **WordPress** — zainstaluj plik `dist/slackline-events-1.5.6.zip`, aktywuj wtyczkę i dodaj na stronie blok Krótki kod z `[slackline_calendar]`.
- **Podgląd** — otwórz `preview/index.html`. Przykładowe zgłoszenia znikają po odświeżeniu. Demo nie wysyła wiadomości.
- **Discord** — skonfiguruj bota w Ustawienia → Slackline zgodnie z dokumentacją. Token pozostaje w WordPressie.

Do utworzenia plików wystarczy Python 3.9 lub nowszy. Hosting wymaga WordPressa 6.2+, PHP 7.4+ i HTTPS. Integracja Discord wymaga Sodium. Wybierz wspieraną wersję PHP. ZIP i wygenerowany HTML są pomijane przez Git.
