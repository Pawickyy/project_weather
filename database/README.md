# Bazy demonstracyjne Pogodynki

Obie bazy zawierają 100 stacji, symulowane pomiary i wykonaną migrację zatwierdzeń. Nie zawierają kont. Wersja `pogodynka_demo.sqlite` ma dodatkowo 72 przykładowe prognozy do zatwierdzenia dla Warszawy i dwóch punktów w Krakowie. Terminy tych wpisów dotyczą 15–17 grudnia 2026 r.

## Pierwsze uruchomienie w PowerShell

W katalogu projektu wykonaj poniższe polecenia. Jeśli masz już bazę w `var`, zachowaj ją. Podmiana pliku usunęłaby lokalne konta i wpisy.

```powershell
php composer.phar install
if (-not (Test-Path var/pogodynka_v2.sqlite)) {
    Copy-Item database/pogodynka_demo.sqlite var/pogodynka_v2.sqlite
}
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:weather:demo --no-debug
php bin/console app:account:create meteorolog@example.org meteorologist Meteorolog
php bin/console app:account:create admin@example.org admin Administrator
php -S localhost:8000 -t public
```

Zapisz wygenerowane hasła lokalnie. Otwórz http://localhost:8000/panel. Stacje są dostępne po zalogowaniu jako meteorolog.

## Odświeżanie

Przed prezentacją uruchom `php bin/console app:weather:demo --no-debug` na bazie demonstracyjnej. Komenda uzupełnia brakujące pełne godziny z ostatnich 8 dni dla aktywnych stacji. Zachowuje istniejące pomiary i wpisy meteorologów. Nie uruchamiaj jej w bazie z rzeczywistymi obserwacjami. Prognozy publiczne aplikacja oblicza podczas wyświetlania strony. Bieżące pomiary tracą świeżość po dwóch godzinach.

## Miejscowości

`places-pl.json` zawiera nazwy i współrzędne z [GeoNames PL.zip](https://download.geonames.org/export/dump/PL.zip), © GeoNames, [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Wybrano kody PPL, PPLA, PPLA2, PPLA3, PPLA4 i PPLC, a następnie pogrupowano punkty w siatkę 0,1°. Panel pokazuje najbliższy punkt w promieniu 20 km. Może to być również dzielnica. Dane działają offline.
