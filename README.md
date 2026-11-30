# SPLIT Gym Log – PHP MVP

Funktioniert ohne Composer, Datenbank und SSH. Benötigt **PHP 8.0 oder neuer** und Webspace.

## Upload / Start

1. Den **Inhalt** dieses Ordners (index.php und data/) per SFTP oder Hosting-Dateimanager in einen eigenen Webordner laden (z. B. `public_html/gym/`).
2. Im Browser `https://deine-domain.at/gym/` öffnen.

**Lokal testen** (falls PHP installiert):

```bash
cd gym_split_php_mvp
php -S localhost:8000
```

Dann `http://localhost:8000` öffnen. Hinweis: PHP Built-in Server ignoriert .htaccess.

## Was drin ist

- 119 Trainingseinheiten aus `data/trainings.json`
- 54 normalisierte Übungstypen
- Progressionsdiagramm mit höchstem **geloggtem Arbeitsgewicht** je Einheit (nicht 1RM)
- Asymmetrische Links-/Rechts-Gewichte bei betroffenen Übungen getrennt
- Monatliche Trainingsfrequenz
- Trainingstagebuch mit A/B/Lower- und Intensitätsfilter, Warm-ups, Arbeitssets, RIR und Rohnotizen
- Chart.js 4 über CDN (Diagramm benötigt eine Internetverbindung; Trainingsliste funktioniert ohne CDN)

## Datenschutz und Zugriffsrechte

Die Anwendung enthält private Trainingsnotizen. **Nicht einfach öffentlich ohne Zugangsschutz hosten.**

- Auf Apache sperrt `data/.htaccess` direkten HTTP-Zugriff auf das JSON.
- Auf **Nginx** muss für `/gym/data/` zusätzlich eine Deny-Regel eingerichtet werden, da Nginx `.htaccess` nicht verarbeitet. Alternativ `data/` außerhalb des Webroots halten und `$dataFile` in `index.php` anpassen.
- Für die gesamte App nach Möglichkeit den **Verzeichnisschutz / Passwortschutz im Hosting-Panel** aktivieren; HTTPS verwenden.

## Aufbau

```
gym_split_php_mvp/
├── index.php
├── data/
│   ├── .htaccess
│   └── trainings.json
└── README.md
```

## Hinweise zur Interpretation

Gewichte werden genau so dargestellt, wie sie in den Logs dokumentiert sind. Kurzhantelwerte (je Hantel) nicht mit Gesamtgewichten von Maschinen oder Langhantel vergleichen. Progressionsgrafik berücksichtigt nur `set_type = working`, nicht Warm-ups oder Testsets. Keine fehlenden Werte werden geschätzt. In späteren Versionen können wir Übungskatalog und Datenpflege weiter verfeinern.
