# SEO-Prüfung (seo_audit)

[English version](https://github.com/alexwenz/seo_audit/blob/main/README.en.md)

Das Addon prüft die Seiten einer REDAXO-Website auf SEO, Lesbarkeit und GEO (Auffindbarkeit in generativen Suchsystemen wie ChatGPT, Perplexity oder Google AI Overviews). Redakteure sehen je Seite eine Ampel, eine Punktzahl und Hinweise in Klartext. Jeder Hinweis sagt, was zu tun ist, und führt zu der Stelle, an der man es behebt.

Geprüft wird das HTML, das die eigene Installation ausliefert. Das Addon ruft dafür jede Seite per HTTP von der eigenen Instanz ab. Fremde Server fragt es nicht.

**Stand: Beta.** Das Addon läuft bisher auf einer Website. Bis Version 1.0.0 können sich Prüfungen, Gewichte und die Schnittstelle für eigene Prüfungen noch ändern. Was sich geändert hat, steht im [Changelog](https://github.com/alexwenz/seo_audit/blob/main/CHANGELOG.md). Fehler und Wünsche bitte [melden](#fehler-melden).

## Was es prüft

### Drei Bereiche

**SEO**

- Titel und Beschreibung: vorhanden, Länge in Pixeln wie im Google-Suchergebnis, Dubletten auf anderen Seiten
- `<html lang>`, `noindex`, Canonical, Sitemap, hreflang bei mehreren Sprachen. Auf Seiten, die in yrewrite bewusst auf noindex stehen, ist ein fehlendes Canonical in Ordnung: yrewrite gibt dort keines aus.
- Hauptbereich `<main>`, genau eine H1, Überschriften ohne Sprünge, Textlänge
- sichtbarer Navigationspfad ohne `BreadcrumbList` (Gewicht 2, Warnung). JSON-LD und Microdata zählen. Berücksichtigt werden nur `nav`-, `ol`- und `ul`-Elemente, an Klasse, ID oder `aria-label` mit „breadcrumb“, „Brotkrumen“, „Navigationspfad“, „Pfadnavigation“ oder „Sie sind hier“ (auch „you are here“) erkannt, und sie brauchen mindestens einen Link. Auf der Startseite und auf Seiten ohne Pfad ist die Prüfung nicht anwendbar. Ein ungültiger JSON-LD-Block wird nicht doppelt gemeldet, der Befund entfällt dann. Der Befund nennt das Template als Ursache und hat keinen Bearbeiten-Link, weil der Webdienstleister die Auszeichnung für alle Seiten auf einmal ergänzt.
- Überschriften und Linktexte, die wie Dateinamen aussehen
- interne Links: vorhanden, aussagekräftiger Linktext, keine Links auf Offline- oder gelöschte Artikel, keine fest eingetragenen absoluten Adressen
- Bilder: Alt-Text, Qualität des Alt-Texts, `width`/`height`, kein `loading="lazy"` beim ersten Bild
- Videos ohne `VideoObject` (Gewicht 2, Warnung): ein sichtbares `<video>` oder ein YouTube- (auch `-nocookie`) bzw. Vimeo-iframe (`src` oder `data-src`) im Hauptbereich. Ein `VideoObject` irgendwo auf der Seite genügt, auch verschachtelt. Die Auszeichnung entsteht im Template oder im Videomodul. Auf geschützten Seiten ist die Prüfung nicht anwendbar, ebenso für Hintergrundvideos (`autoplay` und `muted`, ohne `controls`).
- PDFs: Linktext und Titel in den PDF-Metadaten
- Fokus-Keyword, wenn eins gesetzt ist: Vorkommen in Titel, H1, Beschreibung, erstem Absatz, URL, Zwischenüberschrift und Alt-Text, Häufigkeit im Text, dasselbe Keyword auf einer anderen Seite

**Lesbarkeit** (Deutsch und Englisch)

- Anteil langer Sätze, lange Absätze, lange Textstrecken ohne Zwischenüberschrift
- Anteil an Passivsätzen
- Lesbarkeitswert nach Amstad (Deutsch) bzw. Flesch (Englisch), nur als Hinweis

Lesbarkeit und Passiv melden höchstens Gelb, nie Rot. Für andere Sprachen bleibt der Bereich grau.

**GEO**

- Hauptinhalt steht im ausgelieferten HTML und wird nicht erst per JavaScript nachgeladen
- der erste Absatz nach der H1 beantwortet, worum es geht
- Abschnitte zwischen H2-Überschriften sind für sich verständlich
- JSON-LD: gültiges JSON, `@type` vorhanden, `Product` mit `offers`, Herausgeber auf der Startseite
- sichtbares Datum oder `dateModified`
- Hinweise auf mögliche Auszeichnung (Gewicht 0, Info, kostet nie Punkte): siehe unten

Die Hinweise erscheinen, wenn der Hauptbereich eines dieser Anzeichen zeigt:

- Kontaktdaten (`tel:`, `mailto:` oder `<address>`)
- mindestens zwei Überschriften, die auf „?“ enden
- ein sichtbares Datum
- einen Preis mit € oder EUR

Jeder Hinweis nennt einen möglichen Typ (z.B. `Organization`, `FAQPage`, `Article`, `Product`). Die Redaktion entscheidet, ob er passt, der Webdienstleister setzt ihn um. Enthalten die strukturierten Daten der Seite schon einen passenden Typ, entfällt der Hinweis.

Für jede yrewrite-Domain prüft das Addon außerdem, ob die `robots.txt` bekannte KI-Crawler sperrt und ob es eine `llms.txt` gibt. Auf der Startseite kommt die Prüfung auf den Herausgeber (`geo.publisher`) dazu. Sie bleibt im Bereich GEO.

Inhaltsprüfungen laufen auf `<main>`. Fehlt es, gilt der Selektor aus den Einstellungen, sonst `<body>`.

### Ampel

Jeder Bereich hat eine Ampel. Rot bedeutet mindestens einen Fehler oder Blocker, Gelb mindestens eine Warnung. Grün heißt, alles Bewertete ist in Ordnung. Grau bleibt ein Bereich, in dem nichts zu bewerten war.

### Punkte

Die Punktzahl von 0 bis 100 ist der gewichtete Anteil erfüllter Prüfungen. Jede Prüfung hat ein festes Gewicht. „ok“ zählt voll, eine Warnung halb, Fehler und Blocker zählen nicht. Hinweise („info“) und nicht anwendbare Prüfungen bleiben außen vor. Das Ergebnis wird auf eine ganze Zahl gerundet. Dieselbe Rechnung über die Prüfungen eines Bereichs ergibt die Bereichszahl.

Eine Bereichszahl gibt es erst, wenn mindestens drei Prüfungen des Bereichs gezählt haben (ok, Warnung oder Fehler). Der GEO-Wert stand oft bei 100, weil nur zwei oder drei Prüfungen zählten. Die Seitenleiste zeigt je Bereich „x von y bewertet“. Bei zu wenigen Prüfungen bleibt die Ampel, die Zahl entfällt, und es steht dort „Zu wenige Prüfungen für eine Zahl.“ Die Gesamtpunktzahl ändert sich dadurch nicht.

### Blocker

Vier Prüfungen melden einen Blocker: Titel fehlt, Seite steht auf `noindex`, H1 fehlt, JSON-LD ist kein gültiges JSON. Ein Blocker deckelt die Gesamtpunktzahl auf höchstens 49, ebenso die Zahl seines Bereichs. So lässt sich ein grundlegender Fehler nicht mit vielen Kleinigkeiten ausgleichen.

### Fehler

Ist ein Fehler offen, etwa „Description fehlt“, steht die Gesamtpunktzahl bei höchstens 79, ebenso die Zahl seines Bereichs. Grün (ab 80) heißt damit immer: kein offener Fehler. Steht die Zahl am Deckel, nennt das Panel die Fehler, die ihn halten. Die Hebel von Fehlern und Warnungen sind so gerechnet, als wären die anderen Fehler (und alle Blocker) schon behoben. Sonst zeigte bei zwei offenen Fehlern keiner einen Gewinn, weil der jeweils andere die Zahl weiter auf 79 hält. Weil ein Fehler aus dem Deckel herausführt, steht er beim größten Hebel meist vor den Warnungen.

### Hebel

Der Hebel einer Prüfung sagt, wie viele Punkte die Seite gewinnt, wenn diese Prüfung auf „ok“ kommt. Er ist der Unterschied zwischen zwei gerundeten Punktzahlen: mit der Prüfung auf „ok“ und so, wie sie jetzt ist. Panel, „Aufgaben“ und „Seiten“ zeigen ihn als Zahl mit Pluszeichen, zum Beispiel „+3“. Prüfungen mit Hebel 0 bekommen keine solche Angabe.

Solange ein Blocker offen ist, rechnen alle Hebel so, als wären die Blocker schon behoben. Für einen Blocker B ist der Hebel die Punktzahl mit allen Blockern auf „ok“ minus die Punktzahl mit allen Blockern außer B auf „ok“. Offene Fehler bleiben dabei offen, der Hebel eines Blockers endet also am Fehlerdeckel 79. Für jede andere Prüfung X ist er die Punktzahl mit allen Blockern, allen anderen Fehlern und X auf „ok“ minus dieselbe Punktzahl ohne X. Die Punktzahl steigt deshalb erst um den angezeigten Hebel, wenn kein Blocker mehr offen ist.

„Größter Hebel“ auf der Seite „Seiten“ ist die Prüfung mit dem höchsten Hebel. Bei Gleichstand gewinnt das schlechtere Ergebnis, dann das höhere Gewicht, dann die alphabetisch erste ID.

Die Hebel stehen je Prüfung im Feld `outcomes` der Tabelle `rex_seo_audit_page`. `SeoAudit\Core\Scorer::VERSION` kennzeichnet die Rechenweise (aktuell 3). Ergebnisse älterer Versionen zeigen bis zur nächsten Prüfung keine Bereichszahlen. Geprüfte Zeilen mit `score_version` 0 stammen aus der älteren Rechnung ohne Hebel und gelten bis zur nächsten Prüfung als veraltet.

## Befund im Block bearbeiten

Findet eine Prüfung eine einzelne Stelle im Inhalt, also ein Bild, einen Link, eine Überschrift, einen Absatz oder einen Satz, trägt der Befund die ID des Blocks (Slice), in dem die Stelle steht. Der Link im Panel heißt dann „Block bearbeiten“. Er öffnet den Artikel im Bearbeitungsmodus genau dieses Blocks und springt dorthin (`content/edit` mit `slice_id`, `function=edit` und `#slice<id>`).

Medienbefunde der Stufen Warnung und Fehler, etwa ein fehlender Alt-Text, behalten „Im Medienpool öffnen“ als Hauptknopf. „Block bearbeiten“ kommt als zweiter Knopf dazu. Hinweise (Stufe Info), zum Beispiel fehlende Maße am Bild, zeigen nur Text und keinen Link. Befunde ohne einzelne Fundstelle (Wortzahl, Scores, Anteile) und Befunde aus dem Template (Title, Navigation, Footer, JSON-LD) behalten ihr bisheriges Ziel. Bei Datensatz-Seiten des url-Addons öffnet der Link den Block im Artikel des Profils.

Damit das Addon die Blöcke zuordnen kann, legt es über den Extension Point `SLICE_SHOW` um jeden Slice einen Anfang und ein Ende als HTML-Kommentar: `<!--seo-audit:slice:<id>-->` und `<!--/seo-audit:slice:<id>-->`. Die Kommentare erscheinen nur im Prüfabruf, Besucher bekommen sie nie. Im Artikel-Cache steht dafür eine PHP-Bedingung mit `class_exists()`-Absicherung, sie bleibt auch ohne das Addon harmlos. Bei Installation, Update und Deinstallation leert das Addon den Artikel-Cache (`*.content`), damit die Markierungen in alle Artikel kommen oder wieder verschwinden. Das Aktivieren eines deaktivierten Addons führt die Installation nicht noch einmal aus: Wird das Addon deaktiviert und später wieder aktiviert, fehlen die Block-Links, bis der Artikel-Cache geleert ist (System → Cache löschen).

Der Link fällt auf den Artikel zurück, wenn

- der Block zwischen Prüfung und Klick gelöscht oder verschoben wurde,
- ein Minifier oder ein anderes Addon (`OUTPUT_FILTER`) HTML-Kommentare aus der Ausgabe entfernt,
- ungültiges HTML in einem Modul den Parser ein Element hinter die Endmarkierung schieben lässt.

Wenn die Block-Links fehlen, prüfen Sie zuerst, ob ein Minifier Kommentare entfernt. Gespeicherte Ergebnisse aus älteren Versionen bleiben lesbar. Ihre Links zeigen bis zur nächsten Prüfung auf den Artikel.

## Entwürfe aus den eigenen Daten

Bei einigen Befunden zeigt das Panel einen Entwurf. Er ist ein Auszug aus dem Text der Seite und wird nie umformuliert.

- **Description fehlt:** Der Entwurf stammt aus dem ersten Absatz nach der Hauptüberschrift. Er hat höchstens 155 Zeichen und ist nicht breiter, als die Längenprüfung erlaubt. Gekürzt wird an einem echten Satzende. Abkürzungen wie „z.B.“, „ca.“ oder „u.a.“ zählen nicht als Satzende. Geht das nicht, kürzt das Addon an einer Wortgrenze und hängt „…“ an. Ist der Absatz kürzer als 50 Zeichen oder endet er mit einem Doppelpunkt, gibt es keinen Entwurf.
- **Title doppelt:** Der Entwurf ist die Hauptüberschrift (H1). Fehlt die H1 oder steht sie schon im Title, gibt es keinen Entwurf.
- **Linktext vage:** Vorgeschlagen wird der Titel der Zielseite, aber nur bei Links auf eigene Online-Seiten. Externe und Offline-Ziele bekommen keinen Vorschlag.
- **Überschrift springt:** Das Panel zeigt die Gliederung der Seite als Liste. Die übersprungene Ebene ist mit „Ebene übersprungen“ markiert.
- **Antwort zuerst:** Hier steht ein festes Vorher-Nachher-Beispiel.

Bei „Description fehlt“ und „Title doppelt“ gibt es den Knopf „Ins Feld kopieren“. Er setzt den Entwurf in das SEO-Feld der Seitenleiste (yrewrite, ab REDAXO 5.21 und yrewrite 2.12 in `content/edit`). Die Zeichenzählung läuft mit, der Fokus springt ins Feld. Gespeichert wird erst, wenn die Redaktion speichert. Fehlt das Feld auf der Seite, etwa auf der Detailseite der SEO-Prüfung, ist der Knopf ausgeblendet. Seiten des url-Addons zeigen den Entwurf ohne Knopf, weil ihre Felder im YForm-Datensatz stehen.

Ohne KI gibt es keine Entwürfe für „Zu wenig Text“, lange Sätze, Passiv, Alt-Texte und das Umschreiben des ersten Absatzes. Ergebnisse älterer Versionen zeigen bis zur nächsten Prüfung keine Entwürfe.

## Voraussetzungen

- REDAXO ab 5.21, PHP ab 8.3
- Addons `structure` und `mediapool`
- Die eigene Installation muss sich selbst per HTTP erreichen können.

Der HTML5-Parser `masterminds/html5` liegt im Ordner `vendor` des Addons bei.

Optionale Addons erkennt das Addon selbst:

| Addon | Wofür |
|---|---|
| `yrewrite` | Domains, Adressen der Artikel, Sitemap und Robots-Einstellung je Artikel |
| `url` | Datensatz-Seiten prüfen (siehe [url-Addon](#url-addon)) |
| `cronjob` | nächtlicher Lauf |
| `metainfo` | Knopf „Feld ‚dekorativ‘ anlegen“ für den Medienpool |
| `media_srcset` | Alt-Texte so lesen, wie dieses Addon sie auflöst |
| `metainfo_lang_fields` | `med_alt` je Sprache |
| `seocheckup` | Übernahme der Fokus-Keywords (siehe [Umzug von SEO-CheckUp](#umzug-von-seo-checkup)) |

## Installation und erster Lauf

1. Das Addon von [GitHub](https://github.com/alexwenz/seo_audit) laden („Code“ → „Download ZIP“) und entpacken. Den Ordner `seo_audit-main` in `seo_audit` umbenennen, nach `redaxo/src/addons/` legen und in der Addon-Verwaltung installieren. Im REDAXO-Installer gibt es das Addon noch nicht.
2. Als Admin „SEO-Prüfung“ → „Übersicht“ öffnen. Beim ersten Aufruf steht dort eine Checkliste (siehe unten).
3. „Einrichten und alle Seiten prüfen“ klicken. Lassen Sie das Fenster offen, bis der Lauf fertig ist. Er lässt sich abbrechen und später fortsetzen.

Die Checkliste zeigt:

- ob das Addon jede Domain abrufen kann. Verlangt der Server ein Passwort oder scheitert das SSL-Zertifikat einer lokalen Instanz, steht das passende Feld gleich darunter.
- ob der nächtliche Lauf eingerichtet ist und eine brauchbare Adresse hat. Fehlt er, ist „Anlegen“ schon angehakt.
- ob ein Server-Cron die Cronjobs startet. Wenn nicht, steht der Befehl dafür dabei.
- ob Keywords aus SEO-CheckUp bereitliegen. „Übernehmen“ ist dann angehakt.
- welche Rollen Artikel bearbeiten dürfen, aber kein Recht auf die SEO-Prüfung haben. „Recht geben“ vergibt „SEO-Prüfung nutzen“ (`seo_audit[]`). Wer die Keyword-Liste pflegen soll, braucht zusätzlich `seo_audit[keywords]` aus der Rollenverwaltung.
- die Frage, ob es Seiten hinter einem Login gibt. Mit YCom sind die gesperrten Kategorien schon ausgewählt.

Ist keine Domain erreichbar, richtet der Klick nichts ein. „Überspringen“ beendet die Einrichtung ohne Änderungen.

Danach steht die Checkliste oben in den Einstellungen. Fällt später etwas aus, etwa weil der Cronjob ausgeschaltet wurde, sehen Admins das oben auf der Übersicht. „Nicht mehr melden“ schaltet eine solche Meldung ab, „Wieder melden“ in den Einstellungen schaltet sie wieder ein.

Für viele Websites gibt es denselben Ablauf als Befehl, siehe [Konsole](#konsole).

Nach der Prüfung zeigt die Artikelbearbeitung rechts das Panel „SEO-Prüfung“ mit Punktzahl, Bereichszahlen, Snippet-Vorschau, Fokus-Keyword und Hinweisen. Es steht unter „Metadaten“ und über den Panels von yrewrite. Beim ersten Aufruf ist es zugeklappt, die Kopfzeile zeigt aber schon die Punktzahl mit Ampel. Ist das Ergebnis veraltet oder fehlt es, steht dort „–“. Ob das Panel auf- oder zugeklappt ist, merkt sich REDAXO wie bei den anderen Panels der Seitenleiste.

Speichern prüft nicht sofort, damit es nicht langsamer wird. Wird ein Artikel gespeichert, sein Inhalt geändert oder sein Status umgeschaltet, merkt das Addon ihn zur Prüfung vor. Ändert sich eine Datei im Medienpool, merkt es alle Seiten vor, die sie verwenden. Das Panel erkennt außerdem selbst, wenn sich Artikel, Slices oder yrewrite-Felder seit der letzten Prüfung geändert haben. Geprüft wird beim nächsten Öffnen des Panels, mit „Alle Seiten prüfen“ oder im nächtlichen Lauf.

Offline-Artikel prüft das Addon mit. Prüfungen, die vom Status abhängen (zum Beispiel Canonical und Sitemap), zeigen bei ihnen „nicht anwendbar“, bis der Artikel online ist. Das Panel nennt die Punktzahl deshalb vorläufig und zählt diese Prüfungen auf.

Title, Description und Fokus-Keyword vergleicht das Addon nur mit Seiten, die online sind und zur selben yrewrite-Domain gehören. Die Offline-Kopie eines Artikels kostet das Original also keine Punkte. Bei der Kopie selbst steht die Dublette als Hinweis ohne Abzug. Geht sie online, während das Original noch online ist, zählt die Dublette bei beiden ab ihrer nächsten Prüfung. Soll die Kopie das Original ersetzen, schalten Sie zuerst das Original offline und dann die Kopie online.

Bei einer Dublette stehen die anderen Seiten mit Kategoriepfad und ID im Hinweis, bei Datensatz-Seiten mit URL-Pfad und Datensatz-ID. Ein Klick öffnet die Seite zum Bearbeiten, wenn der Benutzer das Recht dazu hat. Aufgeführt sind höchstens zehn Seiten. Seiten, die der Benutzer nicht sehen darf, werden nur mitgezählt. Darf er keine davon sehen, steht dort nur ihre Zahl. Gibt es die Seiten nicht mehr, sehen Admins die Namen vom Zeitpunkt der Prüfung.

### Update von einer älteren Version

Neue Versionen können die Tabellen ändern, etwa um `profile_id` und einen neuen eindeutigen Index für die Seiten des url-Addons. Ein Update über den Installer führt dazu `update.php` aus. Wer die Dateien von Hand austauscht, installiert das Addon danach in der Addon-Verwaltung erneut. Ergebnisse, Keywords und Prüfschlüssel bleiben dabei erhalten. Das Update leert außerdem den Artikel-Cache. Starten Sie danach „Alle Seiten prüfen“, damit die Befunde ihre Block-Links bekommen. Die Einrichtung erscheint nach einem Update nicht, wenn schon Seiten geprüft wurden. Die Checkliste steht dann in den Einstellungen.

## Die Seiten im Menü

- **Übersicht:** die Startseite. Oben steht, was geklärt werden muss: ein fehlender oder gestörter nächtlicher Lauf, von YCom geschützte Kategorien, die in den Einstellungen fehlen, und Seiten, die sich nicht abrufen ließen. Darunter stehen die Punktzahl der Website, die fünf wichtigsten Aufgaben, die Seiten je Ampelfarbe, der Stand der Keywords und das Ergebnis für die ganze Website (`robots.txt`, `llms.txt`). „Alle Seiten prüfen“ startet hier.
- **Aufgaben:** alles, was offen ist, nach Prüfungen gruppiert, das Wichtigste zuerst. Jede Gruppe sagt einmal, was zu tun ist und wie viele Punkte es je Seite bringt. Aufgeklappt hat jede Seite eine Zeile mit der Fundstelle und dem Knopf „Beheben“.
- **Seiten:** alle geprüften Seiten als Tabelle mit Punktzahl, Ampeln und größtem Hebel. Sie lässt sich sortieren und nach Kategorie, Sprache und Seitentyp filtern. Ein Klick auf eine Ampelfarbe der Übersicht zeigt nur diese Seiten.
- **Keywords:** die Keyword-Liste des Projekts und welche Seite zu welchem Keyword gehört.
- **Einstellungen:** nur für Admins, siehe unten.

Jeder sieht nur Seiten, für die er in REDAXO Rechte hat. Wer nicht alle sehen darf, findet auf der Übersicht statt „Stand der Website“ den „Stand Ihrer Seiten“.

## Einstellungen

„SEO-Prüfung“ → „Einstellungen“, nur für Admins:

- **Einrichtung:** die Checkliste aus [Installation und erster Lauf](#installation-und-erster-lauf).
- **Grenzwerte** und **Lesbarkeit:** Pixelbreiten für Titel und Beschreibung, Mindestlänge des Textes, Keyword-Dichte, Satz-, Absatz- und Abschnittslängen, Anteil langer Sätze und Passivsätze. Ein leeres Feld bedeutet den Standardwert, der daneben steht.
- **Bereiche und Textbereich:** geschützte Kategorien (siehe [Gesperrte Bereiche](#gesperrte-bereiche)), Offline-Artikel, auf die verlinkt werden darf (Linkliste), Kategorien und Templates ohne Längenprüfung, Selektor für den Hauptinhalt. Der Selektor wird nur gebraucht, wenn die Seiten kein `<main>` haben. Erlaubt sind `tag`, `#id`, `.klasse`, `tag.klasse` und `tag#id`. Links auf die Offline-Artikel aus der Linkliste gelten nicht als „Link auf Offline-Artikel“, zum Beispiel bei einem Login-Bereich, der absichtlich offline ist und vom Projekt weitergeleitet wird. Die Einstellung wirkt ab der nächsten Prüfung.
- **URLs und Hosts:** Basis-URL je yrewrite-Domain, zum Beispiel `www.example.de = https://www.example.de`. Meist bleibt das Feld leer, siehe [Mehrere Domains](#mehrere-domains). Dazu weitere Hosts, deren Links als intern zählen.
- **Alternativtexte von Bildern:** Quelle der Alt-Texte. „Automatisch“ nimmt `media_srcset`, wenn es verfügbar ist, sonst das Medienpool-Feld `med_alt`. Mit „Eigenes Feld“ geben Sie die Feldnamen für Alt-Text und „dekorativ“ selbst an.
- **Zugang zur Website:** Benutzername und Passwort für einen Basic-Auth-Schutz des Servers, etwa auf einer Vorschau. Dazu der Schalter „SSL-Zertifikat der eigenen Instanz nicht prüfen“.
- **Serverlast:** Pause nach jeder Seite eines Laufs, in Millisekunden. Voreingestellt sind 200, 0 schaltet die Pause ab.
- **Strukturverwaltung:** Schalter für die Spalte „SEO“ in der Strukturverwaltung. Sie zeigt je Artikel die Punktzahl und je Kategorie, wie viele Online-Seiten samt Unterkategorien Fehler oder Hinweise haben. Ein Klick führt zur Detailseite oder zur gefilterten Liste unter „Seiten“. Grau heißt veraltet, ein Strich heißt ohne Ergebnis. Voreingestellt ist „an“; sichtbar ist die Spalte für alle mit dem Recht `seo_audit[]`.
- **Prüfschlüssel neu erzeugen** (siehe [Sicherheit](#sicherheit)).

## Mehrere Domains

Das Addon prüft die Seiten aller yrewrite-Domains, egal unter welcher Domain das Backend läuft. Dafür ist keine Einstellung nötig.

- Der Abruf geht an die eigene Installation. Die gemeinte Domain steht signiert im Header `X-Seo-Audit-Domain`. Das Addon setzt deren Host in `$_SERVER`, bevor yrewrite die Domain auswählt. Auch das url-Addon und Ihre Templates sehen dann diesen Host.
- Eine lokale Kopie prüft auch Domains, deren Name auf die Live-Website zeigt. Die Live-Website wird dabei nicht abgerufen.
- Regeln in der `.htaccess`, die nur für einen bestimmten Host gelten, greifen bei diesem Abruf nicht. Wenn es darauf ankommt, tragen Sie die Domain unter „Basis-URL je Domain“ mit ihrer eigenen URL ein. Die URL muss zu dieser Installation führen. Eine Vorschau mit eigener Datenbank erkennt den Prüfschlüssel nicht, und geprüft würden deren Inhalte.

## Gesperrte Bereiche

Seiten hinter einem Login (Fachkreise, Mitgliederbereich) prüft das Addon mit. Dafür muss die Sperre des Projekts Prüfabrufe durchlassen. Außerdem muss das Addon wissen, dass die Seite gesperrt ist. Beides sind getrennte Schritte.

### Prüfabrufe durchlassen

Jeder Prüfabruf trägt im Header `X-Seo-Audit` ein kurzlebiges Token. `SeoAudit\Redaxo\AuditRequest::isAuditRequest()` liefert `true` nur, wenn alles davon zutrifft:

- Die Anfrage läuft im Frontend und ist ein GET.
- Das Token ist mit dem Prüfschlüssel dieser Installation signiert und nicht abgelaufen. Es gilt höchstens 600 Sekunden. Der Renderer stellt es für 300 Sekunden aus.
- Das Token gilt genau für die Origin und den Pfad dieser Anfrage. Nennt der Abruf im Header `X-Seo-Audit-Domain` eine andere yrewrite-Domain, gilt es nur für diese.
- Es gibt keinen Parameter `article_id` oder `clang` in GET, POST, REQUEST oder Cookie.

Binden Sie die Abfrage dort ein, wo Ihre Sperre umleitet:

```php
// boot.php eines Projekt-Addons oder des Themes
if (rex::isFrontend()) {
    rex_extension::register('PACKAGES_INCLUDED', static function () {
        $protectedCategoryId = 12;
        $loginArticleId = 34;

        $article = rex_article::getCurrent();
        // getPathAsArray() enthält die eigene Kategorie nicht: Ihre Startartikel prüft getCategoryId().
        if ($article === null
            || (!in_array($protectedCategoryId, $article->getPathAsArray()) && $article->getCategoryId() !== $protectedCategoryId)) {
            return;
        }
        if (projekt_login::isLoggedIn()) { // Ihre bisherige Prüfung
            return;
        }
        // Prüfabrufe der SEO-Prüfung durchlassen
        if (rex_addon::get('seo_audit')->isAvailable() && \SeoAudit\Redaxo\AuditRequest::isAuditRequest()) {
            return;
        }
        rex_redirect($loginArticleId);
    });
}
```

Die Antwort auf einen Prüfabruf bekommt vom Addon die Header `Cache-Control: private, no-store` und `X-Robots-Tag: noindex`. Sperrt ein Template Offline-Artikel selbst, binden Sie die Abfrage dort genauso ein.

### Sperre melden

Das Addon erkennt nicht selbst, dass eine Seite gesperrt ist. Dafür gibt es zwei Wege:

1. In den Einstellungen unter „Geschützte Kategorien“ die Kategorien wählen. Unterkategorien gelten mit.
2. Den Erweiterungspunkt `SEO_AUDIT_PAGE_ACCESS` nutzen, etwa für Sperren nach Template oder YCom-Rechten.

`SEO_AUDIT_PAGE_ACCESS`:

- **Subject:** `'public'`
- **Rückgabe:** `'restricted'` für eine gesperrte Seite, sonst das Subject unverändert
- **Parameter:** `type` (`'article'` oder `'url'`), `article_id`, `clang`. Bei Seiten des url-Addons zusätzlich `profile_id` und `data_id`. `article_id` ist dann der Artikel des url-Profils.

```php
rex_extension::register('SEO_AUDIT_PAGE_ACCESS', static function (rex_extension_point $ep) {
    $article = rex_article::get((int) $ep->getParam('article_id'), (int) $ep->getParam('clang'));
    if ($article !== null && (int) $article->getTemplateId() === 7) {
        return 'restricted';
    }

    return $ep->getSubject();
});
```

Liegt die Seite schon in einer geschützten Kategorie aus den Einstellungen, ruft das Addon den Erweiterungspunkt nicht mehr auf.

Auf gesperrten Seiten zeigen die Prüfungen zu Titel, Beschreibung, `<html lang>`, Indexierung, Fokus-Keyword und GEO „nicht anwendbar“. Inhalt, Bilder, Links und Lesbarkeit werden normal geprüft. Zusätzlich warnt eine Prüfung, wenn eine gesperrte Seite indexierbar ist oder in der Sitemap steht.

## Statistik- und Cache-Addons

Das Addon nimmt Prüfabrufe nicht selbst aus Statistiken aus. Prüfabrufe melden sich mit dem User-Agent `seo_audit-bot/<Version>`. Das Addon `statistics` (geprüft mit Version 3.7.7) erkennt diesen User-Agent als Bot und zählt den Abruf in der Bot-Statistik, nicht als Besuch. Andere Statistik-Werkzeuge filtern Sie bei Bedarf über diesen User-Agent oder mit `AuditRequest::isAuditRequest()`.

Gegen Proxys und Browser-Caches setzt das Addon auf jede Antwort an einen Prüfabruf `Cache-Control: private, no-store`. Ein Seiten-Cache innerhalb von REDAXO, der fertige Seiten speichert, sieht diesen Header womöglich nicht. Ein solcher Cache darf Antworten nicht speichern, für die `AuditRequest::isAuditRequest()` `true` liefert. Sonst landet der Inhalt einer gesperrten Seite im Cache und damit bei Besuchern ohne Login.

## url-Addon

Mit dem Addon `url` prüft das Addon auch Datensatz-Seiten, zum Beispiel einzelne Produkte oder Termine.

- Eine Seite ist eine Wurzelzeile von `rex_url_generator_url`, also weder Struktur- noch Unterpfad-Zeile. Ihr Schlüssel ist Profil, Datensatz und Sprache. Die Zeilen-ID des url-Addons ändert sich bei jeder Neuerzeugung und zählt deshalb nicht.
- Abgerufen wird die Seite wie ein Artikel von der eigenen Installation oder von der eingetragenen Adresse aus den Einstellungen. Der Host muss zu einer yrewrite-Domain gehören. Den Host, der in der url-Zeile steht, ruft das Addon nie direkt ab. Nach einem Dump-Import zeigt er oft noch auf die Herkunftsumgebung.
- Status, Robots-Einstellung, Template und Kategorie kommen vom Artikel des Profils, Adresse und Sitemap-Angabe aus der url-Zeile.
- Speichern eines Datensatzes merkt seine Seiten vor. Löschen entfernt ihre Ergebnisse.
- Fehlt die url-Zeile einer Seite, an der ein Fokus-Keyword oder Synonyme hängen, bleibt die Seite mit dem Hinweis „Diese Seite gibt es nicht mehr.“ in der Liste. So geht das Keyword nicht verloren, wenn die Zeile nur vorübergehend fehlt. Ohne Keyword und Synonyme wird das Ergebnis entfernt.
- Gibt es das Profil nicht mehr, entfernt der nächste vollständige Lauf die Ergebnisse.

Datensatz-Seiten haben kein Panel in der Artikelbearbeitung. Sie erscheinen unter „Seiten“ und öffnen sich auf der Detailseite (`seo_audit/page`). Sehen darf sie, wer die YForm-Tabelle sehen darf. Das Fokus-Keyword ändern darf, wer sie bearbeiten darf.

## Nächtlicher Lauf und Konsole

### Cronjob

Mit dem Addon `cronjob` legt die Einrichtung einen Cronjob an:

- Typ „SEO-Prüfung: Seiten prüfen“, jede Nacht um 3:00 Uhr
- Umfang „Neue und geänderte Seiten“
- Umgebungen Backend und Script, mit erkanntem Server-Cron nur Script
- Höchstdauer 300 Sekunden

Zeit, Umfang und Höchstdauer ändern Sie in der Cronjob-Liste. Ein leerer, ungültiger oder 0-Wert bedeutet 300 Sekunden. Unbegrenzt läuft der Cronjob nie. Ist in PHP `max_execution_time` gesetzt, nutzt der Lauf höchstens 80 % davon. Seiten, die nicht mehr drankommen, folgen beim nächsten Lauf.

Ein Lauf entfernt zuerst Ergebnisse von Seiten, die es nicht mehr gibt. Dann merkt er die Seiten vor und prüft sie. Zuletzt prüft er `robots.txt` und `llms.txt`, wenn die Zeit noch reicht.

Mit dem Umfang „Neue und geänderte Seiten“ prüft der Cronjob:

- Seiten ohne Ergebnis
- Seiten, die seit der letzten Prüfung geändert wurden
- Seiten, die zuletzt nicht erreichbar waren: je Lauf höchstens 50 oder ein Dreißigstel aller Seiten, je nachdem, was mehr ist
- Seiten, die nach einer älteren Bewertung oder mit einer anderen Keyword-Liste geprüft wurden
- ein Dreißigstel aller Seiten, beginnend mit den am längsten nicht geprüften

Änderungen an Templates und Modulen erkennt er nicht sofort. Starten Sie danach „Alle Seiten prüfen“ in der Übersicht. Mit dem Umfang „Alle Seiten“ prüft der Cronjob jedes Mal alles.

Die Umgebung Script gilt, wenn der Cron des Servers die Cronjobs startet. Dafür gehört dieser Befehl in den Cron, z.B. alle fünf Minuten:

```bash
php redaxo/bin/console cronjob:run
```

Ohne ihn läuft der Cronjob in der Umgebung Backend. Dann hängt er sich an einen Seitenaufruf im Backend und macht diesen länger. Die Höchstdauer begrenzt diese Wartezeit. Der Seitenaufruf hält dabei die Sitzung offen, deshalb warten auch andere Tabs desselben Redakteurs, bis der Lauf endet.

Den Cronjob-Eintrag entfernt die Deinstallation des Addons. Wer das Addon nur deaktiviert, kennt den Cronjob-Typ nicht mehr, und der Cronjob meldet jede Nacht „Class … not found“. Löschen Sie den Eintrag in der Cronjob-Liste, bevor Sie das Addon deaktivieren.

### Konsole

```bash
php redaxo/bin/console seo_audit:check
php redaxo/bin/console seo_audit:check --article=12 --article=15
php redaxo/bin/console seo_audit:check --article=12 --clang=2
php redaxo/bin/console seo_audit:check --changed
php redaxo/bin/console seo_audit:check --max-seconds=600
```

- ohne Option: alle Seiten
- `--changed`: neue und geänderte Seiten, wie der Cronjob
- `--article=ID`: nur diesen Artikel, mehrfach möglich, in allen Sprachen
- `--clang=ID`: mit `--article` nur diese Sprache
- `--max-seconds=N`: Zeitbudget für den Lauf, nicht mit `--article`. Standard ist 0, also unbegrenzt. Unbegrenzt gibt es nur auf der Konsole.

`seo_audit:setup` richtet das Addon ohne Rückfragen ein und prüft danach neue und geänderte Seiten, beim ersten Mal also alle. Der Befehl legt den nächtlichen Lauf an, übernimmt Keywords aus SEO-CheckUp und trägt in YCom gesperrte Kategorien ein. Er lässt sich wiederholen und legt nichts doppelt an.

```bash
php redaxo/bin/console seo_audit:setup --dry-run
php redaxo/bin/console seo_audit:setup
php redaxo/bin/console seo_audit:setup --protected=12 --role=3 --no-check
```

- `--dry-run`: nur die Checkliste zeigen, nichts ändern
- `--no-cron`: nächtlichen Lauf nicht anlegen
- `--no-import`: Keywords nicht übernehmen
- `--no-check`: Seiten danach nicht prüfen
- `--protected=ID`: Kategorie hinter einem Login, mehrfach möglich. Bereits eingetragene Kategorien bleiben stehen.
- `--role=ID`: Rolle, die das Recht `seo_audit[]` bekommt, mehrfach möglich

Der Befehl endet mit dem Fehlercode 1, solange ein Problem besteht oder der nächtliche Lauf fehlt. Mit `--no-cron` zählt der fehlende Lauf nicht.

Cronjob und Konsole rufen nur über `https` ab. Maßgeblich ist die „URL der Website“ in den REDAXO-Systemeinstellungen. Steht dort noch `http`, reicht es, wenn derselbe Host in yrewrite mit `https` eingetragen ist. Andere yrewrite-Domains zählen nicht, sonst würde eine lokale Kopie die Live-Website prüfen. Hat eine Domain einen Eintrag unter „Basis-URL je Domain“, gilt für sie dieser. Für Artikel, die zu keiner Domain gehören, gilt immer die „URL der Website“. Würde auch nur eine Domain ohne `https` abgerufen, bricht der Lauf ab und die Meldung nennt sie. Mit `--article` endet der Befehl mit einem Fehlercode, wenn eine Seite nicht geprüft werden konnte. Der Lauf über alle Seiten tut das, wenn die Prüfung von `robots.txt` und `llms.txt` scheitert.

## Umzug von SEO-CheckUp

Das Addon `seocheckup` speichert ein Fokus-Keyword je Seite in der Spalte `seocu_keyword` von `rex_article` und, falls vorhanden, `rex_url_generator_url`. Solange dort Keywords liegen, die noch nicht übernommen sind, bietet die Einrichtung sie an.

1. Bei der Einrichtung „Übernehmen“ angehakt lassen oder den Haken später in den Einstellungen setzen. Seiten, die in der SEO-Prüfung schon ein Keyword haben, bleiben unverändert. Jede Seite bekommt höchstens ein Keyword. Bei Seiten des url-Addons gewinnt das Keyword der Wurzelzeile, sonst das erste nicht leere nach Zeilen-ID. Übernommene Seiten werden zur Prüfung vorgemerkt.
2. Danach `seocheckup` deinstallieren. Seine Deinstallation entfernt die Spalten aus `rex_article` (geprüft mit Version 1.7.0).

## Eigene Prüfungen

Projekte können eigene Prüfungen ergänzen, zum Beispiel für ein Modul, dessen Markup das Addon nicht kennt. Dafür gibt es den Erweiterungspunkt `SEO_AUDIT_CHECKS`.

- **Subject:** `list<CheckInterface>`, vorbelegt mit den Standardprüfungen (`DefaultChecks::all()`)
- **Parameter:** `ref` (`SeoAudit\Core\PageRef`), die Seite, die gerade geprüft wird
- **Rückgabe:** die Liste, gern um eigene Prüfungen erweitert

Das Addon übernimmt nur Elemente, die `CheckInterface` implementieren. Trägt eine Prüfung eine ID, die schon vergeben ist, wird sie verworfen (die frühere gewinnt) und im Systemlog vermerkt. Wirft ein Callback eine Ausnahme oder liefert er keine Liste, gelten die Standardprüfungen, und die Prüfung läuft weiter. Dasselbe gilt, wenn das Addon jedes Element der Liste verwerfen müsste. Eine bewusst leere Liste bleibt leer.

Beginnen Sie die ID mit einem Projektpräfix (`projekt.download_title`), damit sie nicht mit künftigen Standardprüfungen kollidiert.

### Minimalbeispiel

Die Registrierung gehört in eine `boot.php` oder Include-Datei des Projekts, die Klasse an eine Stelle, die der Autoloader kennt:

```php
if (rex_addon::get('seo_audit')->isAvailable()) {
    rex_extension::register('SEO_AUDIT_CHECKS', static function (rex_extension_point $ep) {
        $checks = $ep->getSubject();
        $checks[] = new projekt_seo_demo_check();

        return $checks;
    });
}
```

```php
use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class projekt_seo_demo_check extends AbstractCheck
{
    public function id(): string { return 'projekt.demo'; }
    public function group(): Group { return Group::Content; }
    public function weight(): int { return 1; }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        // Elemente mit einer Klasse im Hauptbereich finden, ohne Regex auf HTML:
        $boxes = $doc->byClass($main->element, 'teaser', 'div');
        if ($boxes === []) {
            return [$this->finding(Severity::Na, 'none')];
        }

        return [$this->finding(Severity::Ok, 'ok')];
    }
}
```

Eine Prüfung liefert immer mindestens ein Finding: bei Erfolg `Severity::Ok`, wenn es nichts zu prüfen gibt `Severity::Na`. Ein Fix-Ziel setzen Sie mit `FixTarget::media($datei)`, `FixTarget::article($id)` oder `FixTarget::CONTENT`. Die Gruppe (`Group`) bestimmt den Bereich: `Meta`, `Index`, `Content`, `Media` und `Keyword` zählen zu SEO, `Readability` zu Lesbarkeit, `Geo` zu GEO.

### Das Dokument nur lesen

Alle Prüfungen einer Seite teilen sich ein `Document`. Links und Bilder sammelt es je Bereich einmal und hält sie zwischengespeichert. Prüfungen dürfen das `Document` und seine DOM-Knoten (etwa `$main->element`) deshalb nur lesen. Wer Knoten ändert oder entfernt, verfälscht die Ergebnisse der Prüfungen danach. Für Text ohne bestimmte Elemente gibt es `Document::textWithout($scope, ['nav', 'footer', '[hidden]'])`. Die Methode arbeitet auf einer Kopie und nimmt Tag-Namen sowie `[attribut]` und `[attribut=wert]`.

### Kernmeldungen ersetzen

Meldet Ihre Prüfung dasselbe genauer als eine Standardprüfung, soll der Redakteur es nicht doppelt sehen. Dafür implementiert Ihre Prüfung zusätzlich `SeoAudit\Core\Check\SupersedesFindings`:

```php
final class projekt_seo_demo_check extends AbstractCheck implements SupersedesFindings
{
    public function supersedes(): array
    {
        return ['content.filename_text'];
    }
    // ...
}
```

Das Addon entfernt dann aus den Meldungen der genannten Standardprüfungen jede, deren Fundstelle (`locator`) mit der Fundstelle einer Warnung, eines Fehlers oder Blockers Ihrer Prüfung übereinstimmt. Groß- und Kleinschreibung, Leerraum und weiche Trennstriche zählen beim Vergleich nicht. Bleibt von der Standardprüfung nichts übrig, gilt sie als „nicht anwendbar“ und beeinflusst Ampel und Punktzahl nicht mehr. Setzen Sie deshalb bei Ihren Findings den `locator` auf den Text, den die Standardprüfung ebenfalls meldet.

### Texte

Der Meldungsschlüssel folgt dem Schema `seo_audit_<id>_<fall>`, wobei der Punkt der ID zum Unterstrich wird. `$this->finding(Severity::Ok, 'ok')` in `projekt.demo` ergibt `seo_audit_projekt_demo_ok`. Legen Sie die Texte in einer Sprachdatei des Projekts an, je Backend-Sprache eine. `{0}`, `{1}` stehen für die Parameter des Findings in ihrer Reihenfolge. Optional beschriftet `seo_audit_task_<id>` die Gruppe auf der Seite „Aufgaben“, und `seo_audit_task_<id>_howto` sagt dort in einem Satz, was zu tun ist.

Für das Panel gibt es je Meldungsschlüssel drei weitere Schlüssel:

- `<messageKey>_title`: Kurztitel des Eintrags, z.B. `seo_audit_projekt_demo_none_title`
- `<messageKey>_title_plural`: Kurztitel bei mehreren Fundstellen, `{0}` ist die Anzahl
- `<messageKey>_explain`: Erklärtext, der bei mehreren Fundstellen einmal über der Liste steht. Der Handlungsteil beginnt mit der Marke aus dem Sprachschlüssel `seo_audit_explain_howto` (Deutsch „So geht’s:“, Englisch ‘How to fix it:’) und wird fett dargestellt.

Optional zeigt der Befund ein Beispiel, wenn es die Sprachschlüssel `<messageKey>_example_before` und `<messageKey>_example_after` gibt (Vorher und Nachher).

Fehlen die Schlüssel für Titel und Erklärtext, zeigt das Panel den ersten Satz der Meldung. Der Erklärtext erscheint nur, wenn jedes Finding der Meldung einen `locator` hat.

### Kontext einer Fundstelle

Mit dem Parameter `context` von `finding()` geben Sie einer Fundstelle die nächste Überschrift davor mit. Das Panel zeigt sie unter dem Namen des Eintrags als „unter „…““. Für Bilder und Links steht der Wert schon bereit: `Image::$context` und `Link::$context` enthalten die letzte sichtbare Überschrift vor dem Element im Prüfbereich, gekürzt auf 80 Zeichen. Ein Link in einer Überschrift bekommt diese Überschrift. Die Standardprüfungen für Bilder und Links reichen den Wert weiter.

### Was eigene Prüfungen nutzen sollen

Aus `lib/Core` sollen eigene Prüfungen nur diese öffentlichen Klassen nutzen: `CheckInterface`, `AbstractCheck`, `SupersedesFindings`, `Finding`, `Severity`, `Group`, `FixTarget`, `Document`, `MainArea`, `PageSnapshot`, `CheckContext` und `SeoAudit\Core\Check\Content\FilenameLikeText`. `FilenameLikeText::matches($text)` prüft, ob ein Text wie ein Dateiname aussieht. Die Methode ist rein und bleibt stabil. Medienpool-Dateien ordnet `$c->media->resolve($src)` zu. `Document::byClass()` findet Elemente über ein ganzes Klassentoken. Selektoren mit Kombinatoren gibt es nicht.

## Abruf über das Addon „api“

Ist das Addon [`api`](https://github.com/FriendsOfREDAXO/api) installiert (es braucht YForm und YRewrite), lassen sich die Ergebnisse als JSON abrufen, zum Beispiel für ein Dashboard über mehrere Websites. Alle Abrufe lesen nur und starten keine Prüfung.

| Adresse (`GET`) | Inhalt |
|---|---|
| `/api/seo_audit/status` | Kurzstand der Website: Punktzahl, Seiten je Ampelfarbe, veraltete Seiten, letzte Prüfung. Zählt nur Online-Seiten. |
| `/api/seo_audit/pages` | alle Seiten mit Punktzahl, Ampeln und größtem Hebel, wie unter „Seiten“ |
| `/api/seo_audit/findings` | je Seite dazu die Befunde mit Erklärung, Fundstelle und Entwurf. Mit `id` nur eine Seite. |

Das Token legen Sie unter „API“ → „Token“ an und senden es als Kopfzeile `Authorization: Bearer …` mit. Jeder Abruf hat ein eigenes Recht mit dem Namen der Route, zum Beispiel `seo_audit/status`.

- **Parameter:** `clang` (ID oder Kürzel, leer = alle Sprachen), `type` (`article` oder `url`), `red=1` (nur rote Ampeln), `online=1` (nur Online-Seiten, bei Datensatz-Seiten zählt der Artikel des Profils), `page` und `per_page`. Bei `pages` auch `category`, `sort` und `dir`, bei `findings` auch `id` und `profile`. Ungültige Werte ergeben den Status 400. Alle Parameter beschreibt „API“ → „OpenAPI“.
- **Listen** kommen als `data` und `meta` (`page`, `per_page`, `total`).
- **Fehlende Werte** sind `null`, nicht 0, etwa die Punktzahl einer Weiterleitung.
- **Abruf vom Server aus:** `api` lässt Abrufe aus dem Browser einer anderen Domain nicht zu. Holen Sie die Daten per PHP, dann bleibt auch das Token auf dem Server.
- **Sprache der Texte** ist die Standardsprache aus den REDAXO-Systemeinstellungen.
- **Rechte:** Ein Token gilt für die ganze Website, Kategorie- und Sprachrechte wirken hier nicht. `pages` nennt auch Namen und Fokus-Keywords von Offline-Seiten und geschützten Bereichen sowie die Adresse des Backends, `findings` dazu Textauszüge. Geben Sie diese Rechte nur frei, wenn die Gegenstelle das sehen darf. Für einen Überblick reicht `seo_audit/status`.
- **Status 401 trotz gültigem Token:** Steht `required_scope` in der Antwort, fehlt dem Token dieses Recht. Sonst liegt es oft am Server: Manche Apache-Server reichen die Kopfzeile `Authorization` nicht an PHP weiter. Die nötigen Zeilen für die `.htaccess` stehen in der README von `api`.

So sieht die Antwort von `status` aus:

```json
{
  "generated_at": "2026-12-16T09:30:00+01:00",
  "addon_version": "1.0.0-beta9",
  "light": "red",
  "score": 81,
  "pages": { "total": 120, "red": 3, "yellow": 41, "green": 70, "unchecked": 6, "stale": 4 },
  "open_findings": 188,
  "possible_gain": 9,
  "last_checked_at": "2026-12-16T03:12:40+01:00",
  "site": { "checked_at": "2026-12-16T03:00:02+01:00", "warnings": 1 }
}
```

| Feld | Bedeutung |
|---|---|
| `light`, `lights` | `red`, `yellow`, `green` oder `grey` (ohne Ergebnis). `light` ist die schlechteste Ampel. |
| `score`, `possible_gain` in `status` | Durchschnitt der Seiten mit aktueller Bewertung |
| `pages.unchecked` | Seiten ohne Ergebnis: noch nicht geprüft, Weiterleitung oder nicht abrufbar |
| `pages.stale`, `stale` | Inhalt oder Bewertung hat sich seit der letzten Prüfung geändert |
| `open_findings` | Zahl der Prüfungen mit Befund, nicht der einzelnen Fundstellen. In `status` nur aus Seiten mit aktueller Bewertung |
| `site` | Prüfung von `robots.txt` und `llms.txt` über alle Domains, `null` ohne Prüfung |
| `state` | `ok`, `redirect`, `unreachable` oder `never_checked` |
| `online` | bei Seiten des url-Addons immer `true` |
| `severity` | `warning`, `error` oder `blocker` (verhindert, dass die Seite gefunden wird) |

## Datenschutz

Das Addon speichert keine personenbezogenen Daten, auch nicht, wer eine Prüfung ausgelöst hat. Gespeichert werden je Seite unter anderem das letzte Prüfergebnis, Titel und Beschreibung, das Fokus-Keyword mit Synonymen und die verwendeten Medien. Die Keyword-Liste des Projekts hat je Eintrag ein freies Notizfeld (`rex_seo_audit_keyword.note`). Tragen Sie dort keine personenbezogenen Daten ein. Eine neue Prüfung überschreibt das alte Ergebnis. Fundstellen enthalten Textausschnitte der Seite, etwa Überschriften, Linktexte und Alt-Texte. Bei gesperrten Seiten stehen damit Ausschnitte aus dem geschützten Bereich in der Datenbank.

Gelöscht werden die Ergebnisse:

- sofort, wenn ein Artikel, eine Kategorie samt Inhalt, eine Sprache oder ein Datensatz des url-Addons im Backend gelöscht wird. Löschungen über das Frontend, die REST-Schnittstelle oder einen Import räumt der nächste vollständige Lauf auf.
- beim nächsten vollständigen Lauf („Alle Seiten prüfen“, Cronjob, Konsole ohne `--article`) für alle Seiten, die es nicht mehr gibt. Ausgenommen sind Datensatz-Seiten mit Fokus-Keyword oder Synonymen, deren url-Zeile fehlt (siehe [url-Addon](#url-addon)).
- vollständig bei der Deinstallation, zusammen mit allen Einstellungen

Prüfabrufe gehen nur an die eigene Installation und an die Basis-URLs aus den Einstellungen. Das Addon sendet keine Seiteninhalte an andere Dienste.

## Sicherheit

**Prüfschlüssel.** Die Tokens der Prüfabrufe sind mit einem geheimen Schlüssel signiert (HMAC-SHA256). Er liegt in `rex_config` unter `seo_audit/token_secret`, zusammen mit der Server-Adresse, für die er erzeugt wurde. Wird die Datenbank in eine andere Umgebung kopiert, passt die Server-Adresse nicht mehr. Der nächste Prüfabruf erzeugt dann von selbst einen neuen Schlüssel. Bei Verdacht auf Missbrauch ersetzt „Prüfschlüssel neu erzeugen“ in den Einstellungen ihn sofort. Der Schlüssel steht trotzdem in jedem Datenbank-Dump und jedem Backup. Wer einen Dump der Live-Datenbank hat, kann damit Tokens für die Live-Seite erzeugen, bis dort ein neuer Schlüssel erzeugt wurde. Behandeln Sie Dumps entsprechend.

**Basic-Auth-Passwort.** Das Passwort für den Zugangsschutz steht im Klartext in `rex_config` und damit auch in Dumps und Backups. Das Backend zeigt es nie an. Das Addon sendet es nur über https und nur an die Server-Adresse oder eine eingetragene Basis-URL aus den Einstellungen. Legen Sie dafür einen eigenen technischen Zugang an.

**„SSL-Zertifikat der eigenen Instanz nicht prüfen“.** Nur für lokale Instanzen, deren Zertifikat sich nicht prüfen lässt, etwa mit einer selbst erzeugten Zertifizierungsstelle. Der Schalter gilt nur für die Server-Adresse aus den Systemeinstellungen. Für eingetragene Basis-URLs bleibt die Prüfung immer an. Auf einer Live-Website bleibt der Schalter aus.

**Abrufziele.** Das Addon ruft nur Adressen ab, die es selbst kennt: die Server-Adresse, die yrewrite-Domains und die Basis-URLs aus den Einstellungen. Weiterleitungen folgt es nicht. Adressen oder Hosts aus Anfrage-Parametern nimmt es nie an. Für welche Domain ein Abruf gilt, steht in einem Header, den das Token mit signiert.

**Backend.** Alle schreibenden Aktionen laufen per POST mit CSRF-Token und Rechteprüfung. Die Einstellungen sind nur für Admins.

## Grenzen

- Hinter einem Proxy, der TLS beendet, muss Symfony den Proxy als vertrauenswürdig kennen. Sonst sieht `isAuditRequest()` `http` statt `https`, die Origin passt nicht, und gesperrte Seiten bleiben zu. REDAXO hat dafür keine eigene Einstellung. Rufen Sie `Symfony\Component\HttpFoundation\Request::setTrustedProxies()` früh im Projekt auf.
- Ohne yrewrite lassen sich gesperrte Seiten nicht prüfen. Der Core liefert sie unter `index.php?article_id=…`, und `isAuditRequest()` lehnt Anfragen mit `article_id` ab.
- Das Addon sieht das ausgelieferte HTML. Was erst JavaScript nachlädt, fehlt in der Prüfung.
- Ein Video hinter einem Consent-Manager ist im HTML oft nur ein Platzhalter. Die Prüfung „Video ohne Auszeichnung“ erkennt es dann nicht.
- Seiten über 5 MB prüft es nicht. Ein Abruf wartet höchstens 15 Sekunden.
- Lesbarkeit gibt es für Deutsch und Englisch. Die Passiv-Erkennung arbeitet mit Wortmustern und meldet deshalb nur Gelb.
- Externe Links prüft das Addon nicht, weil das Anfragen an fremde Server bedeuten würde.
- Der Selektor für den Hauptinhalt kennt nur einfache Formen ohne Kombinatoren.
- Block-Links brauchen die Slice-Kommentare im Prüfabruf. Entfernt ein Minifier sie, öffnen die Links den Artikel.
- Mit `--article` prüft die Konsole nur Artikel, keine Datensatz-Seiten des url-Addons.

## Fehler melden

Am besten als [Issue auf GitHub](https://github.com/alexwenz/seo_audit/issues). Diese Angaben helfen:

- Version von REDAXO, PHP und Addon
- installierte Addons aus der Tabelle unter [Voraussetzungen](#voraussetzungen)
- Wortlaut der Meldung und das HTML der Stelle, um die es geht
- bei „Die Seite konnte nicht geprüft werden“ oder einer Fehlermeldung im Backend der Eintrag aus „System“ → „Logdateien“

Entfernen Sie vorher Passwörter, Personendaten und Inhalte aus geschützten Bereichen.

## Lizenz

MIT, siehe [LICENSE](https://github.com/alexwenz/seo_audit/blob/main/LICENSE). Autor: Alex Wenz.
