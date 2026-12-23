# Changelog

## 1.0.0-beta15 (2026-12-23)

- Ganze Website: Die Angabe zur `llms.txt` ist entfallen. Sie war freiwillig, brachte keine Punkte und war nie eine Aufgabe. Das Addon ruft die Datei auch nicht mehr ab.

---

- Whole website: the note about `llms.txt` is gone. It was voluntary, brought no points and was never a task. The addon no longer fetches the file either.

## 1.0.0-beta14 (2026-12-23)

Neue Startseite. „Aufgaben“ und „Seiten“ stehen jetzt im Menü.

- „Aufgaben“ und „Seiten“ waren bisher zwei Reiter unter den Kennzahlen der Übersicht und leicht zu übersehen. Jetzt sind es eigene Menüpunkte. Alte Lesezeichen leiten dorthin weiter.
- Übersicht: Sie zeigt auf einen Blick die Punktzahl der Website, die fünf wichtigsten Aufgaben, die Seiten je Ampelfarbe, den Stand der Keywords und das Ergebnis für die ganze Website. Von dort geht es zu den Einzelheiten.
- Übersicht: Der Kasten „Bitte prüfen“ sammelt oben alles, was geklärt werden muss. Fehlt der nächtliche Lauf oder ist er gestört, steht die Folge dabei und ein Link zur richtigen Stelle.
- Übersicht: Schützt YCom Kategorien, die in den Einstellungen fehlen, meldet der Kasten sie. Bisher stand das nur in der Checkliste. Die Meldung lässt sich abschalten.
- Aufgaben: Die Liste kommt ohne Aufzählungszeichen aus. Jede Seite hat eine eigene Zeile mit Fundstelle und „Beheben“. Was zu tun ist, steht einmal über der Gruppe statt in jedem Eintrag.
- Dubletten: Darf ein Benutzer keine der anderen Seiten sehen, steht dort nur noch ihre Zahl. Bisher standen ihre Namen da, in der Aufgabenliste und im Panel.
- Eigene Prüfungen: `seo_audit_task_<id>_howto` liefert den Satz, der über der Gruppe steht.

---

New start page. "Tasks" and "Pages" are now in the menu.

- "Tasks" and "Pages" used to be two tabs below the figures on the overview and were easy to miss. They are now menu items of their own. Old bookmarks redirect there.
- Overview: it shows the score of the website, the five most important tasks, the pages per traffic light colour, the state of the keywords and the result for the whole website at a glance. From there you get to the details.
- Overview: the box "Please check" at the top collects everything that needs attention. If the nightly run is missing or failing, it names the consequence and links to the right place.
- Overview: if YCom protects categories that are missing in the settings, the box reports them. Before, only the checklist said so. The message can be turned off.
- Tasks: the list no longer uses bullet points. Every page has its own row with the location and "Fix". What to do is said once above the group instead of in every entry.
- Duplicates: if a user may not see any of the other pages, only their number is shown. Before, their names were shown, in the task list and in the panel.
- Custom checks: `seo_audit_task_<id>_howto` provides the sentence shown above the group.

## 1.0.0-beta13 (2026-12-23)

- Canonical: Auf Seiten, die in yrewrite bewusst auf noindex stehen, wird ein fehlendes Canonical nicht mehr bemängelt. yrewrite gibt dort absichtlich keines aus.
- Doppelter Titel, doppelte Beschreibung, doppeltes Fokus-Keyword: Die anderen Seiten stehen jetzt mit Kategoriepfad und ID da, mit Link zur Bearbeitung. Bisher stand dort nur der Artikelname. Seiten, die der Benutzer nicht sehen darf, werden nur mitgezählt.
- Nächtlicher Lauf: Steht in den Systemeinstellungen noch `http`, reicht es, wenn derselbe Host in yrewrite mit `https` eingetragen ist. Zählt yrewrite nicht, weil dort andere Hosts stehen, erklärt das die Meldung.
- Nächtlicher Lauf und Konsole: `https` wird jetzt für jede Domain einzeln geprüft. Bisher galt die Prüfung als bestanden, sobald im Feld „Adressen je Domain“ irgendeine Zeile stand. Wer dort eine URL mit `http` eingetragen hat oder bei `http` in den Systemeinstellungen nur einen Teil der Domains, bekommt nun eine Meldung statt eines Laufs. Das gilt auch, wenn es Artikel ohne Domain gibt und in den Systemeinstellungen `http` steht.
- „Offline-Seiten ausblenden“ und `online=1` in der Schnittstelle: Datensatz-Seiten, deren Profil-Artikel offline ist, zählen jetzt als offline.
- Panel: Wer das Keyword einer Datensatz-Seite leert, die es nicht mehr gibt, bekommt eine Bestätigung statt einer Fehlermeldung.
- Einstellungen: „Adressen je Domain“ heißt jetzt „Basis-URL je Domain“. Der Hilfetext erklärt, wann man das Feld braucht, und nennt ein Beispiel.

Starten Sie nach dem Update einmal „Alle Seiten prüfen“. Bestehende Ergebnisse zeigen sonst bis zur nächsten Prüfung den alten Stand.

---

- Canonical: a missing canonical is no longer reported on pages set to noindex on purpose in yrewrite. yrewrite deliberately does not output one there.
- Duplicate title, description or focus keyword: the other pages are now listed with category path and ID and link to the edit page. Before, only the article name was shown. Pages the user may not see are only counted.
- Nightly run: if the system settings still say `http`, it is enough that the same host is entered with `https` in yrewrite. If yrewrite does not count because it contains other hosts, the message explains why.
- Nightly run and console: `https` is now checked for each domain. Before, the check passed as soon as the field "Addresses per domain" contained any line. If you entered a URL with `http` there, or only some of the domains while the system settings say `http`, you now get a message instead of a run. This also applies if there are articles without a domain and the system settings say `http`.
- "Hide offline pages" and `online=1` in the API: record pages whose profile article is offline now count as offline.
- Panel: clearing the keyword of a record page that no longer exists now shows a confirmation instead of an error.
- Settings: "Addresses per domain" is now called "Base URL per domain". The help text explains when you need the field and gives an example.

Start "Check all pages" once after the update. Otherwise existing results show the old state until the next check.

## 1.0.0-beta12 (2026-12-16)

Einrichtung mit einem Klick und weniger Last auf dem Server.

- Nach der Installation zeigt die Übersicht eine Checkliste. Sie prüft, ob alle Domains erreichbar sind und ob nächtlicher Lauf, Rechte der Redaktion und geschützte Kategorien eingerichtet sind. Ein Klick legt an, was fehlt, und prüft danach alle Seiten.
- Für mehrere Websites: `seo_audit:setup` macht dasselbe auf der Konsole. Mit `--dry-run` zeigt der Befehl nur, was fehlt.
- Läuft der Cronjob nicht mehr oder meldet er Fehler, steht das für Admins in der Übersicht. Die Meldung lässt sich abschalten.
- Einstellungen: Die Checkliste ersetzt die Abschnitte „Nächtlicher Lauf“ und „Übernahme aus SEO-CheckUp“.
- Cronjob: Er prüft jetzt nur neue und geänderte Seiten. Unveränderte Seiten kommen reihum dazu, jede spätestens nach 30 Läufen. Bestehende Cronjobs stellen sich automatisch um. Wer weiter jedes Mal alles prüfen will, stellt im Cronjob den Umfang „Alle Seiten“ ein.
- Nicht erreichbare Seiten fragt der Cronjob je Lauf nur in begrenzter Zahl erneut ab: höchstens 50 oder ein Dreißigstel aller Seiten. Fallen viele Seiten auf einmal aus, belastet das den Server nicht zusätzlich.
- Konsole: `seo_audit:check --changed` prüft dieselbe Auswahl. Ohne Option werden weiter alle Seiten geprüft.
- Beim Prüfen vieler Seiten wartet das Addon nach jeder Seite 200 Millisekunden. Die Pause lässt sich in den Einstellungen ändern oder abschalten.
- Haben viele Seiten des url-Addons denselben Titel, braucht ihre Prüfung nur noch wenige Datenbankabfragen statt mehrerer hundert.
- „Alle Seiten prüfen“ merkt die Seiten gesammelt vor und startet schneller.
- Übersicht und Aufgaben: Konnten Seiten nicht geprüft werden, stehen dort jetzt Anzahl und Grund. Vorher las sich eine gescheiterte Prüfung wie „keine offenen Aufgaben“.
- „Es gibt keine llms.txt“ steht nur noch da, wenn die Datei wirklich fehlt, nicht mehr bei gescheiterter Verbindung.
- Übersicht: Auf Websites mit mehreren Sprachen endete das Filtern mit „Alle Sprachen“ in der Fehlermeldung „Clang id "0" doesn't exist“. Das ist behoben.

Nach Änderungen an Templates oder Modulen einmal „Alle Seiten prüfen“ starten. Der Cronjob erkennt sie nicht sofort.

---

Setup with one click and less load on the server.

- After the installation, the overview shows a checklist. It checks whether all domains can be reached and whether the nightly run, the editors' permissions and protected categories are set up. One click creates what is missing and then checks all pages.
- For several websites: `seo_audit:setup` does the same on the console. With `--dry-run`, the command only shows what is missing.
- If the cronjob no longer runs or reports errors, admins see that in the overview. The message can be turned off.
- Settings: the checklist replaces the sections "Nightly run" and "Import from SEO-CheckUp".
- Cronjob: it now only checks new and changed pages. Unchanged pages are added in turn, each one after 30 runs at the latest. Existing cronjobs switch over automatically. To keep checking everything every time, set the scope "All pages" in the cronjob.
- Per run, the cronjob retries only a limited number of pages that could not be reached: at most 50 or one thirtieth of all pages. If many pages fail at once, this puts no extra load on the server.
- Console: `seo_audit:check --changed` checks the same selection. Without an option, all pages are still checked.
- When checking many pages, the addon waits 200 milliseconds after each page. You can change or turn off the pause in the settings.
- If many pages of the url addon share the same title, checking them takes only a few database queries instead of several hundred.
- "Check all pages" queues the pages in bulk and starts faster.
- Overview and tasks: if pages could not be checked, the number and the reason are now shown there. Before, a failed check looked like "no open tasks".
- "There is no llms.txt" only appears if the file is really missing, no longer when the connection failed.
- Overview: on websites with several languages, filtering with "All languages" ended in the error "Clang id "0" doesn't exist". This is fixed.

Start "Check all pages" once after changing templates or modules. The cronjob does not notice such changes right away.

## 1.0.0-beta11 (2026-12-16)

- Übersicht: Bei rund 5000 geprüften Seiten brach sie mit „Allowed memory size exhausted“ ab. Sie kommt jetzt auch dort mit 128 MB aus.
- Übersicht, Aufgaben und Keywords: Seiten des url-Addons brauchten je fünf Datenbankabfragen. Bei 2700 solchen Seiten sind es jetzt rund 100 statt 13.500.
- Übersicht: Die Seitentabelle zeigt 100 Seiten auf einmal, darunter lässt sich blättern.
- Aufgaben: Jede Gruppe zeigt die ersten 50 Einträge. „Alle anzeigen“ öffnet die ganze Gruppe zum Blättern. Bei Bildern aus dem Medienpool stehen die ersten 20 Seiten, auf denen sie vorkommen.

Bestehende Ergebnisse bleiben gültig, eine neue Prüfung ist nicht nötig.

---

- Overview: with around 5000 checked pages it failed with "Allowed memory size exhausted". It now stays within 128 MB there too.
- Overview, tasks and keywords: pages from the url addon needed five database queries each. With 2700 such pages it is now around 100 instead of 13,500.
- Overview: the page table shows 100 pages at a time, with page links below.
- Tasks: each group shows the first 50 entries. "Show all" opens the whole group with page links. Images from the media pool list the first 20 pages they appear on.

Existing results remain valid, no new check is needed.

## 1.0.0-beta10 (2026-12-16)

Mehrere Domains in einer Installation. Bisher prüfte das Addon nur die Domain, unter der man im Backend angemeldet war. Alle anderen blieben ohne Ergebnis.

- Alle yrewrite-Domains werden geprüft, egal unter welcher Domain das Backend läuft. Einträge unter „Adressen je Domain“ sind dafür nicht mehr nötig. Bestehende Einträge gelten weiter.
- Eine lokale Kopie prüft auch die Domains, die auf die Live-Website zeigen. Abgerufen wird dabei nur die lokale Kopie.
- Title, Description und Fokus-Keyword werden nur noch innerhalb einer Domain verglichen.
- `robots.txt` und `llms.txt` werden je Domain geprüft.
- Prüfabrufe auf gesperrte Seiten funktionieren jetzt auch auf anderen Ports als 80 und 443.
- Übersicht: „Offene Aufgaben“ zählt jetzt genauso wie die Aufgabenliste, und die Liste nennt ihre Gesamtzahl. Vorher stand oben eine kleinere Zahl.
- Übersicht: Der Text zum erreichbaren Schnitt war falsch. Gerechnet wird mit behobenen Fehlern, nicht mit allen Aufgaben.
- Übersicht: Die Seitentabelle passt jetzt auch in schmale Fenster neben die Navigation.

Nach dem Update einmal „Alle Seiten prüfen“ starten.

---

Multiple domains in one installation. Until now the addon only checked the domain you were logged in to in the backend. All others stayed without a result.

- All yrewrite domains are checked, no matter which domain the backend runs on. Entries under "Addresses per domain" are no longer needed for this. Existing entries still apply.
- A local copy also checks the domains that point to the live website. Only the local copy is fetched.
- Title, description and focus keyword are only compared within one domain.
- `robots.txt` and `llms.txt` are checked per domain.
- Audit requests to protected pages now also work on ports other than 80 and 443.
- Overview: "Open tasks" now counts the same way as the task list, and the list shows its total. Before, the number at the top was smaller.
- Overview: the text about the achievable average was wrong. It is based on fixed errors, not on all tasks.
- Overview: the page table now also fits narrow windows next to the navigation.

Run "Check all pages" once after the update.

## 1.0.0-beta9 (2026-12-16)

Ergebnisse dort, wo man sie braucht: in der Strukturverwaltung und per API für ein eigenes Dashboard.

- Strukturverwaltung: neue Spalte „SEO“. Artikel zeigen ihre Punktzahl, Kategorien die Zahl der Online-Seiten mit Fehlern oder Hinweisen, samt Unterkategorien. Ein Klick führt zur passenden Ansicht. Unter „Einstellungen“ abschaltbar, voreingestellt an.
- Neue Abrufe über das Addon `api`: `seo_audit/status`, `seo_audit/pages` und `seo_audit/findings`, nur lesend, jeweils mit eigenem Recht. Getestet mit `api` 1.3. Näheres in der README.
- Übersicht: Punktzahl, Verteilung aller Seiten und offene Aufgaben stehen in einem Block. Die Knöpfe darunter filtern die Tabelle nach Rot, Gelb, Grün und „ohne Ergebnis“.
- Die Übersicht braucht bei vielen Artikeln deutlich weniger Datenbankabfragen.

An den Prüfungen und der Punktzahl ändert sich nichts, bestehende Ergebnisse bleiben gültig.

---

Results where you need them: in the structure administration and through an API for your own dashboard.

- Structure administration: new column "SEO". Articles show their score, categories the number of online pages with errors or warnings, including subcategories. A click leads to the matching view. Can be switched off under "Settings", on by default.
- New requests through the addon `api`: `seo_audit/status`, `seo_audit/pages` and `seo_audit/findings`, read-only, each with its own permission. Tested with `api` 1.3. See the README for details.
- Overview: score, distribution of all pages and open tasks are combined in one block. The buttons below filter the table by red, yellow, green and "no result".
- The overview needs far fewer database queries when there are many articles.

Checks and scores are unchanged, existing results stay valid.

## 1.0.0-beta8 (2026-12-15)

Erste Version auf GitHub, für den Test außerhalb des eigenen Projekts.

- Neuer Reiter „Hilfe“ mit der Dokumentation (`README.md`, im englischen Backend `README.en.md`)
- README: Installation von GitHub und Angaben für Fehlermeldungen

An den Prüfungen und der Punktzahl ändert sich nichts.

---

First version on GitHub, for testing outside our own project.

- New tab "Help" with the documentation (`README.md`, in an English backend `README.en.md`)
- README: installation from GitHub and what to include in a bug report

Checks and scores are unchanged.

## 1.0.0-beta7 (2026-12-15)

Offline-Artikel zählen nicht mehr als Dublette. Anlass: Die Offline-Kopie eines Artikels bekam weniger Punkte als das Original, weil REDAXO die Description mitkopiert.

- Title, Description und Fokus-Keyword werden nur noch mit Seiten verglichen, die online sind. Eine Arbeitskopie kostet das Original keine Punkte mehr.
- Ist die geprüfte Seite selbst offline, steht eine Dublette als Hinweis unter „Weitere Angaben“ und kostet keine Punkte.
- Das Panel nennt die Punktzahl einer Offline-Seite vorläufig und zählt auf, welche Prüfungen erst online dazukommen.
- Die Rechnung bleibt gleich (`Scorer::VERSION` 3). Bestehende Ergebnisse ändern sich mit der nächsten Prüfung; „Alle Seiten prüfen“ aktualisiert sie sofort.

---

Offline articles no longer count as duplicates. Reason: the offline copy of an article scored lower than the original, because REDAXO copies the description as well.

- Title, description and focus keyword are only compared with pages that are online. A working copy no longer costs the original any points.
- If the checked page itself is offline, a duplicate appears as a note under "More details" and costs no points.
- The panel calls the score of an offline page provisional and lists the checks that are added once it is online.
- The calculation stays the same (`Scorer::VERSION` 3). Existing results change with the next check; "Check all pages" updates them right away.

## 1.0.0-beta6 (2026-12-12)

Ein offener Fehler deckelt die Punktzahl auf 79. Anlass: Auf einer Website standen 25 Seiten ohne Description auf Grün.

- Gesamt- und Bereichszahl stehen bei offenem Fehler bei höchstens 79 (gelb); Blocker deckeln weiter auf 49. Grün heißt damit: kein offener Fehler.
- Steht die Zahl am Deckel, nennt das Panel die Fehler, die ihn halten.
- Hebel von Fehlern und Warnungen sind so gerechnet, als wären die anderen Fehler schon behoben, wie bisher bei Blockern.
- `Scorer::VERSION` ist jetzt 3; alle Seiten zeigen bis zur nächsten Prüfung keine Zahlen. „Alle Seiten prüfen“ holt sie zurück.

---

An open error caps the score at 79. Reason: on one website, 25 pages without a description showed green.

- With an open error, the total and area scores stay at 79 or lower (yellow); blockers still cap at 49. Green therefore means: no open error.
- When the score sits at the cap, the panel names the errors holding it there.
- Gains of errors and warnings are calculated as if the other errors were already fixed, as before for blockers.
- `Scorer::VERSION` is now 3; all pages show no scores until the next check. "Check all pages" brings them back.

## 1.0.0-beta5 (2026-12-12)

- Das Panel in der Artikelbearbeitung steht jetzt unter „Metadaten“ und über den Panels von yrewrite (bisher ganz unten). Die Prüfung gegen den gespeicherten Stand läuft weiter nach yrewrite.
- Das Panel ist zugeklappt; die Kopfzeile ist ein Knopf und zeigt die Punktzahl mit Ampel, bei veraltetem oder fehlendem Ergebnis „–“. Das gilt auch, solange das Panel noch das alte Ergebnis mit dem Hinweis auf die Neuprüfung zeigt. Nach einer Neuprüfung zieht die Kopfzeile nach.
- Ob das Panel auf- oder zugeklappt ist, merkt sich REDAXO wie bei den anderen Panels der Seitenleiste.

---

- The panel in the article editor now sits below "Metadata" and above the yrewrite panels (previously at the bottom). The comparison with the saved state still runs after yrewrite.
- The panel is collapsed; its header is a button and shows the score with the traffic light, or "–" when the result is outdated or missing. This also applies while the panel still shows the old result with the recheck note. After a recheck the header updates.
- REDAXO remembers whether the panel is open or closed, as for the other sidebar panels.

## 1.0.0-beta4 (2026-12-12)

Das Addon empfiehlt Auszeichnung und zeigt Bereichszahlen erst ab drei bewerteten Prüfungen. Anlass: Der GEO-Wert stand oft bei 100, weil nur zwei oder drei Prüfungen zählten.

- Neue Prüfung „Navigationspfad ohne Auszeichnung“ (SEO, Gewicht 2, Warnung): sichtbarer Pfad ohne `BreadcrumbList` in JSON-LD oder Microdata; nicht anwendbar auf der Startseite, auf Seiten ohne Pfad und bei einem ungültigen JSON-LD-Block (der ist schon als Blocker gemeldet); ohne Bearbeiten-Link, weil das Template betroffen ist
- Neue Prüfung „Video ohne Auszeichnung“ (SEO, Gewicht 2, Warnung): sichtbares `<video>` oder YouTube-/Vimeo-iframe im Hauptbereich ohne `VideoObject`; nicht anwendbar auf geschützten Seiten, bei einem ungültigen JSON-LD-Block und für Hintergrundvideos (`autoplay` und `muted`, ohne `controls`); ein Video hinter dem Consent-Manager ist im HTML oft nur ein Platzhalter und wird nicht erkannt
- Neue Prüfung für Hinweise auf mögliche Auszeichnung (GEO, Gewicht 0, Info, kostet nie Punkte): Hinweise bei Kontaktdaten, mindestens zwei Fragen-Überschriften, sichtbarem Datum oder Preis; entfällt, wenn die strukturierten Daten schon einen passenden Typ enthalten
- Bereichszahl erst, wenn mindestens drei Prüfungen des Bereichs gezählt haben; die Seitenleiste zeigt „x von y bewertet“, bei ein oder zwei gezählten Prüfungen die Ampel ohne Zahl mit dem Satz „Zu wenige Prüfungen für eine Zahl.“, ohne gezählte Prüfung nur die graue Ampel; die Gesamtpunktzahl bleibt gleich
- `Scorer::VERSION` ist jetzt 2; Ergebnisse älterer Versionen zeigen bis zur nächsten Prüfung keine Bereichszahlen
- Die Prüfung des Herausgebers auf der Startseite (`geo.publisher`) bleibt im Bereich GEO

---

The addon recommends markup and shows area scores only from three rated checks. Reason: the GEO score often stood at 100 because only two or three checks counted.

- New check "Breadcrumb trail without markup" (SEO, weight 2, warning): visible trail without `BreadcrumbList` in JSON-LD or Microdata; not applicable on the start page, on pages without a trail and with an invalid JSON-LD block (already reported as a blocker); no edit link, because the template is affected
- New check "Video without markup" (SEO, weight 2, warning): visible `<video>` or YouTube/Vimeo iframe in the main area without `VideoObject`; not applicable on restricted pages, with an invalid JSON-LD block and for background videos (`autoplay` and `muted`, without `controls`); a video behind the consent manager is often only a placeholder in the HTML and is not detected
- New check for hints of possible markup (GEO, weight 0, info, never costs points): hints for contact details, at least two question headings, a visible date or a price; dropped when the structured data already contains a matching type
- Area score only when at least three checks of the area have counted; the sidebar shows "x of y checked", with one or two checks counted the traffic light without a number and the sentence "Too few checks for a number.", with none counted only the grey light; the total score stays the same
- `Scorer::VERSION` is now 2; results from older versions show no area scores until the next check
- The publisher check on the start page (`geo.publisher`) stays in the GEO area

---

## 1.0.0-beta3 (2026-12-04)

Das Panel zeigt Entwürfe aus den eigenen Daten der Seite.

- „Description fehlt“: Entwurf aus dem ersten Absatz nach der H1, höchstens 155 Zeichen und nicht breiter, als die Längenprüfung erlaubt, gekürzt an einem Satzende (Abkürzungen wie „z.B.“ zählen nicht) oder an einer Wortgrenze mit „…“; unter 50 Zeichen oder bei Doppelpunkt am Ende kein Entwurf
- „Title doppelt“: Entwurf aus der H1, keiner bei fehlender H1 oder wenn sie schon im Title steht
- Knopf „Ins Feld kopieren“ setzt den Entwurf in das yrewrite-Feld der Seitenleiste (`content/edit`), speichert aber nicht; fehlt das Feld, ist der Knopf ausgeblendet; Seiten des url-Addons zeigen den Entwurf ohne Knopf
- „Linktext vage“: Titel der Zielseite als Vorschlag, nur bei Links auf eigene Online-Seiten
- „Überschrift springt“: Gliederung der Seite als Liste, übersprungene Ebene markiert
- Befunde zeigen ein Vorher-Nachher-Beispiel, wenn die Sprachschlüssel `<messageKey>_example_before` und `<messageKey>_example_after` existieren; „Antwort zuerst“ nutzt das
- Neue Einstellung „Offline-Artikel, auf die verlinkt werden darf“ (Bereich „Bereiche“, Linkliste): Links auf diese Artikel gelten nicht als „Link auf Offline-Artikel“
- Ergebnisse älterer Versionen zeigen bis zur nächsten Prüfung keine Entwürfe

---

The panel shows drafts built from the page's own data.

- "Description missing": draft from the first paragraph after the H1, 155 characters at most and no wider than the length check allows, cut at a sentence end (abbreviations like "e.g." do not count) or at a word boundary with "…"; no draft under 50 characters or if the paragraph ends with a colon
- "Same title as on other pages": draft from the H1, none if the H1 is missing or already part of the title
- Button "Copy to field" puts the draft into the yrewrite field of the sidebar (`content/edit`) but does not save; the button is hidden if the field is missing; pages of the url addon show the draft without the button
- "Link text does not name the target": title of the target page as suggestion, only for links to your own online pages
- "Heading skips a level": outline of the page as a list, skipped level marked
- Findings show a before-and-after example if the language keys `<messageKey>_example_before` and `<messageKey>_example_after` exist; "Summary below the heading missing" uses it
- New setting "Offline articles that may be linked" (area "Areas and main content", link list): links to these articles do not count as "link to offline article"
- Results from older versions show no drafts until the next check

---

## 1.0.0-beta2 (2026-12-04)

Befunde öffnen den betroffenen Block direkt im Bearbeitungsmodus.

- Befunde mit einzelner Fundstelle (Bild, Link, Überschrift, Absatz, Satz) tragen die Slice-ID; der Link „Block bearbeiten“ öffnet `content/edit` mit `slice_id` und springt zu `#slice<id>`
- Medienbefunde der Stufen Warnung und Fehler behalten „Im Medienpool öffnen“ und bekommen „Block bearbeiten“ als zweiten Knopf; Hinweise (Info) zeigen nur Text
- Der Extension Point `SLICE_SHOW` legt um jeden Slice Start- und Endmarkierungen als HTML-Kommentar, nur im Prüfabruf; im Artikel-Cache steht eine PHP-Bedingung mit `class_exists()`-Absicherung
- Installation, Update und Deinstallation leeren den Artikel-Cache (`*.content`)
- Rückfall auf den Artikel, wenn der Block gelöscht oder verschoben wurde, ein Minifier oder `OUTPUT_FILTER` die Kommentare entfernt oder ungültiges Modul-HTML den Parser ein Element hinter die Endmarkierung schiebt
- Befunde ohne einzelne Fundstelle und Template-Befunde behalten ihr Ziel; Ergebnisse älterer Versionen bleiben lesbar, ihre Links zeigen bis zur nächsten Prüfung auf den Artikel

Nach dem Update „Alle Seiten prüfen“ starten.

---

Findings open the affected block directly in edit mode.

- Findings with a single location (image, link, heading, paragraph, sentence) carry the slice ID; the link "Edit block" opens `content/edit` with `slice_id` and jumps to `#slice<id>`
- Media findings of level warning and error keep "Open in media pool" and get "Edit block" as a second button; notes (info) show text only
- The extension point `SLICE_SHOW` wraps every slice in start and end markers as HTML comments, in audit requests only; the article cache holds a PHP condition guarded by `class_exists()`
- Install, update and uninstall clear the article cache (`*.content`)
- Fallback to the article when the block was deleted or moved, a minifier or `OUTPUT_FILTER` removes the comments, or invalid module HTML makes the parser move an element behind the end marker
- Findings without a single location and template findings keep their target; results from older versions stay readable, their links point to the article until the next check

After the update, start "Check all pages".

---

## 1.0.0-beta1 (2026-12-02)

Erste veröffentlichte Version.

- SEO-Prüfungen für Meta-Daten, Indexierung, Struktur, Links, Bilder, PDFs und Fokus-Keyword; Ampel, Punktzahl, Bereichszahlen und Hebel je Prüfung
- Panel „SEO-Prüfung“ in der Artikelbearbeitung mit Snippet-Vorschau und Fokus-Keyword; Prüfung nach dem Speichern über eine Warteschlange
- Übersicht aller Seiten mit Aufgabensicht und „Alle Seiten prüfen“; Keyword-Liste je Sprache mit Abdeckung
- Lesbarkeit auf Deutsch und Englisch, GEO-Prüfungen, Prüfung von `robots.txt` und `llms.txt`
- Gesperrte Bereiche und Offline-Artikel prüfbar: Prüf-Token je Origin und Pfad, `AuditRequest::isAuditRequest()`, Erweiterungspunkt `SEO_AUDIT_PAGE_ACCESS`
- Datensatz-Seiten des url-Addons mit eigener Detailseite
- Cronjob „alle Seiten prüfen“ und Konsolenbefehl `seo_audit:check`
- Übernahme der Fokus-Keywords aus SEO-CheckUp
- Erweiterungspunkt `SEO_AUDIT_CHECKS` für eigene Prüfungen
- Oberfläche auf Deutsch und Englisch

Bestehende Installationen bekommen beim Update die Spalte `profile_id` und einen neuen eindeutigen Index in `rex_seo_audit_page`. Danach „Alle Seiten prüfen“ starten.

---

First published version.

- SEO checks for meta data, indexing, structure, links, images, PDFs and focus keyword; traffic light, score, area scores and gain per check
- "SEO Audit" panel in the article editor with snippet preview and focus keyword; checks after saving through a queue
- Overview of all pages with task view and "Check all pages"; keyword list per language with coverage
- Readability in German and English, GEO checks, checks of `robots.txt` and `llms.txt`
- Protected areas and offline articles can be checked: audit token per origin and path, `AuditRequest::isAuditRequest()`, extension point `SEO_AUDIT_PAGE_ACCESS`
- Dataset pages of the url addon with their own detail page
- Cronjob "check all pages" and console command `seo_audit:check`
- Import of focus keywords from SEO-CheckUp
- Extension point `SEO_AUDIT_CHECKS` for custom checks
- Backend in German and English

Existing installations get the column `profile_id` and a new unique index in `rex_seo_audit_page` on update. Then start "Check all pages".
