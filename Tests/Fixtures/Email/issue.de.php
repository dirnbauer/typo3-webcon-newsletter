<?php

declare(strict_types=1);

// A fictional issue. Pages and news mixed, with and without image, with the long compounds German is known for.
return [
    'title' => 'Lab-Brief Jänner 2027',
    'subject' => 'Lab-Brief Jänner 2027: Barrierefreiheit, neue Vorlagen und ein Blick in die Werkstatt',
    'preheader' => 'Zwölf Beiträge aus dem Lab: was neu ist, was sich geändert hat und was als Nächstes kommt.',
    'intro' => '<p>Guten Morgen,</p><p>das neue Jahr beginnt im Lab mit <strong>drei größeren Neuerungen</strong> und einer Reihe kleiner Verbesserungen. Wer nur zwei Minuten hat, liest den ersten Beitrag. Alle anderen finden unten die ganze Übersicht, und im <a href="https://newsletter.example/de/archiv">Archiv</a> die früheren Ausgaben.</p>',
    'closing' => "Bis zum nächsten Mal,\nIhr Team vom Desiderio Lab",
    'items' => [
        ['title' => 'Barrierefreiheitsstärkungsgesetz: was sich für bestehende Websites ändert', 'text' => 'Seit dem Stichtag gelten die Anforderungen auch für viele Angebote, die bisher ausgenommen waren. Wir zeigen an drei Beispielen, welche Bausteine betroffen sind und wie eine Prüfung in der Praxis abläuft.', 'path' => 'beitraege/barrierefreiheitsstaerkungsgesetz', 'source' => 'pages', 'image' => 1, 'date' => '2027-01-11'],
        ['title' => 'Fünfzehn Farbwelten, eine Vorlage', 'text' => 'Die Themenvorlagen folgen jetzt auch im Newsletter der Gestaltung der Website: Farben, Rundungen und Schrift kommen aus denselben Werten, hell wie dunkel.', 'path' => 'beitraege/farbwelten', 'source' => 'pages', 'image' => 0, 'date' => '2027-01-08'],
        ['title' => 'Veranstaltungskalender mit Anmeldung', 'text' => 'Termine lassen sich nun mit Anmeldefrist, Warteliste und Bestätigungsmail anlegen. Die Übersicht filtert nach Ort, Reihe und Zeitraum.', 'path' => 'aktuelles/veranstaltungskalender', 'source' => 'news', 'image' => 2, 'date' => '2027-01-07'],
        ['title' => 'Datenschutz-Folgenabschätzung für Formulare: eine Checkliste', 'text' => 'Welche Angaben braucht ein Formular wirklich? Eine kurze Liste mit zwölf Fragen, die vor der Veröffentlichung jedes neuen Formulars beantwortet sein sollten.', 'path' => 'beitraege/datenschutz-folgenabschaetzung', 'source' => 'pages', 'image' => 0, 'date' => '2026-12-18'],
        ['title' => 'Wartungsfenster am 21. Jänner', 'text' => 'Zwischen 22 und 23 Uhr werden die Server aktualisiert. Die Website bleibt erreichbar, das Speichern im Backend ist in dieser Stunde nicht möglich.', 'path' => 'aktuelles/wartungsfenster', 'source' => 'news', 'image' => 0, 'date' => '2027-01-12'],
        ['title' => 'Aus der Werkstatt: Suche mit Rechtschreibvorschlägen', 'text' => 'Die Suche schlägt bei Tippfehlern nun passende Begriffe vor und erklärt, warum ein Treffer erscheint. Ein Blick auf die Einstellungen dahinter.', 'path' => 'beitraege/suche', 'source' => 'pages', 'image' => 3, 'date' => '2026-12-15'],
        ['title' => 'Mitgliederbereich: Anmeldung ohne Passwort', 'text' => 'Wer möchte, meldet sich künftig mit einem Link aus der E-Mail an. Das Passwort bleibt als zweite Möglichkeit bestehen.', 'path' => 'aktuelles/mitgliederbereich', 'source' => 'news', 'image' => 0, 'date' => '2027-01-05'],
        ['title' => 'Stellenausschreibungen strukturiert veröffentlichen', 'text' => 'Offene Stellen erscheinen mit den Angaben, die Suchmaschinen für ihre Stellenanzeigen erwarten: Arbeitsort, Beschäftigungsart und Bewerbungsfrist.', 'path' => 'beitraege/stellenausschreibungen', 'source' => 'pages', 'image' => 0, 'date' => '2026-12-10'],
        ['title' => 'Glossar: Fachbegriffe automatisch erklären', 'text' => 'Begriffe aus dem Glossar werden im Fließtext erkannt und beim ersten Vorkommen erklärt.', 'path' => 'beitraege/glossar', 'source' => 'pages', 'image' => 0, 'date' => '2026-12-04'],
        ['title' => 'Neue Bildformate, kleinere Seiten', 'text' => 'Bilder werden in modernen Formaten ausgeliefert, wo der Browser sie versteht. Im Schnitt sinkt das Gewicht einer Seite um ein Drittel.', 'path' => 'aktuelles/bildformate', 'source' => 'news', 'image' => 4, 'date' => '2026-12-02'],
        ['title' => 'Rechtschreibprüfung im Editor', 'text' => 'Der Editor markiert Tippfehler in vier Sprachen, ohne dass Texte das Haus verlassen.', 'path' => 'aktuelles/rechtschreibpruefung', 'source' => 'news', 'image' => 0, 'date' => '2026-11-27'],
        ['title' => 'Rückblick: das Jahr 2026 in Zahlen', 'text' => 'Wie viele Seiten, Formulare und Übersetzungen im vergangenen Jahr entstanden sind, und was wir daraus für 2027 mitnehmen.', 'path' => 'beitraege/rueckblick-2026', 'source' => 'pages', 'image' => 0, 'date' => '2026-11-20'],
    ],
];
