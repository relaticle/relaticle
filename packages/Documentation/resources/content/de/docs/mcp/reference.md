---
title: MCP-Tools aufrufen und Einträge filtern
description: Alle Tools des MCP-Servers von Relaticle, die Filtersprache seiner Listen-Tools, seine Schema-Ressourcen, sein Prompt CRM Overview und seine Ratenlimits.
order: 7
updated: "2026-12-25"
related: [docs/mcp/overview, docs/mcp/any-mcp-client, docs/rest-api/overview]
source: c92d47c97595
---

Der MCP-Server von Relaticle bietet {{ fact:mcp.tool_count }} Tools für die Einträge, Follow-up-Sequenzen, E-Mails und Dateien eines Arbeitsbereichs. Die Listen-Tools für Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen liefern bis zu 25 Einträge pro Seite und nehmen einen JSON-`filter` mit bis zu 20 Bedingungen an.

## Verfügbare Tools

Der Server stellt {{ fact:mcp.tool_count }} Tools bereit. Sie decken Kontokontext, entitätsübergreifende Suche, Analyse des Arbeitsbereichs, vollständiges CRUD für fünf CRM-Entitäten, Beziehungsverwaltung, Follow-up-Sequenzen, Datei-Uploads, das Lesen synchronisierter E-Mails, die Verwaltung von E-Mail-Entwürfen sowie das Senden und Terminieren von E-Mails ab. Eine Verbindung ohne E-Mail-Zugriff sieht {{ fact:mcp.tool_count_without_email }} Tools.

### Entitätsübergreifende Suche

{{ fact:mcp.tools.discovery }}

### Konto

{{ fact:mcp.tools.account }}

### Analyse des Arbeitsbereichs

{{ fact:mcp.tools.workspace }}

### Unternehmen

{{ fact:mcp.tools.companies }}

### Personen

{{ fact:mcp.tools.people }}

### Verkaufschancen

{{ fact:mcp.tools.opportunities }}

### Aufgaben

{{ fact:mcp.tools.tasks }}

### Notizen

{{ fact:mcp.tools.notes }}

### Sequenzen

Eine Sequenz ist eine geordnete Liste von Schritten, jeweils mit einer Wartezeit davor: eine E-Mail, eine Aufgabe, eine Notiz oder eine Änderung am Datensatz. Ein Anruf ist eine Aufgabe, deren Titel das sagt. Ein E-Mail- oder Aufgabenschritt wird zu einer Aufgabe für ein Mitglied des Arbeitsbereichs, es sei denn, ein E-Mail-Schritt soll ohne Person laufen. Ein Notizschritt und ein Änderungsschritt schreiben ohne Person in den Datensatz des Laufs. Kein Tool sendet, genehmigt oder wiederholt eine E-Mail einer Sequenz. Das Lesen erfordert Lesezugriff. Das Aufnehmen erfordert zusätzlich die Berechtigung zum Erstellen, das Veröffentlichen oder das Aktualisieren einer Aufnahme die Berechtigung zum Aktualisieren, und das Speichern eines Entwurfs alle drei. Das Duplizieren, Archivieren, Wiederherstellen oder Löschen erfordert diese drei und dazu die Berechtigung zum Löschen.

Ein Tool sieht und ändert eine Sequenz nur so weit, wie die Person es in der App darf. Das Freigeben einer Sequenz, das Hinzufügen von Dateien zu einer E-Mail, das Aufnehmen von mehr als {{ fact:sequences.max_records }} Einträgen in einem Aufruf und das Exportieren sind nur in der App möglich.

{{ fact:mcp.tools.sequences }}

In Relaticle Cloud brauchen diese Tools einen bezahlten Tarif. Ohne ihn liefert jeder Aufruf einen Fehler, der das sagt.

Die schreibenden Tools nehmen in `records` bis zu {{ fact:sequences.max_records }} Einträge an und liefern pro Eintrag ein Ergebnis, in der gesendeten Reihenfolge. Ein abgelehnter Eintrag enthält `error`. Lesen Sie daher jedes Ergebnis.

`list-sequences-tool` filtert nach `status` (`draft`, `on`, `off` oder `archived`), `author_id` und `favorite` und sortiert nach `name`, `created_at`, `last_activity` oder `in_progress`. Archivierte Sequenzen lässt es weg, es sei denn, Sie fragen nach diesem Status.

`manage-sequences-tool` nimmt den Befehl `duplicated`, `archived`, `restored` oder `deleted` an. Eine Kopie ist ein neuer Entwurf mit denselben Schritten, Einstellungen und derselben Beschreibung, ohne Personen, Aktivierung oder Postfachfreigabe. `archived` schaltet die Sequenz aus. Die Personen darin laufen weiter, es sei denn, Sie übergeben `stop_runs: true`. Fragen Sie daher die Person, für die Sie arbeiten. Nach `restored` bleibt die Sequenz ausgeschaltet. `deleted` funktioniert nur bei einer Sequenz, die nie veröffentlicht wurde.

Um einen Eintrag aufzunehmen, rufen Sie `preview-enrollment-tool` auf und übergeben Sie jedes zurückgegebene `record` mit einer `request_id` an `enroll-records-tool`. Jedes Ergebnis enthält eine `disposition`: `started`, `pending`, `existing`, `review` oder `skip`. Nur `started` und `pending` bedeuten, dass eine Aufnahme existiert. Die anderen drei enthalten kein `error`. `request_id` ist ein Idempotenzschlüssel, beim Aufnehmen und bei `update-sequence-run-tool`: Eine Wiederholung mit derselben ID ändert nichts und liefert die Aufnahme in ihrem aktuellen Zustand. Verwenden Sie für jeden neuen Versuch eine neue ID, auch nach `review`.

Hat eine Person mehrere Adressen, meldet die Vorschau `review` und listet sie unter `addresses` auf. Übergeben Sie die gewählte Adresse als `address` oder eine leere Zeichenkette für keine. `starts_on` legt den Tag fest, ab dem der erste Schritt geplant wird. `mailbox_id` legt das Postfach fest, aus dem die E-Mails gesendet werden: ein eigenes Postfach aus `list-email-accounts-tool`, das die Person in der App für die Sequenz erlaubt hat. Ohne diese Angabe sendet das Standardpostfach der für die Aufnahme zuständigen Person. Kein Tool kann das Postfach eines Teammitglieds nutzen oder darum bitten.

`publish-sequence-tool` veröffentlicht den gespeicherten Entwurf und setzt `accept_starts`. Um neue Aufnahmen ein- oder auszuschalten, ohne Entwurfsänderungen zu veröffentlichen, übergeben Sie `publish: false` zusammen mit `accept_starts`.

Ein E-Mail-Schritt kann `subject` und `body` enthalten. Schreiben Sie eine Variable als `{{recipient.first_name}}` oder als `{{recipient.first_name|there}}`, um einen Ersatztext zu verwenden, wenn der Wert leer ist. `get-sequence-tool` listet alle Variablen des Arbeitsbereichs unter `variables` auf. `preview-enrollment-tool` gibt den für jeden Datensatz ausgefüllten Text unter `messages` zurück. Die Werte werden erneut ausgefüllt, wenn ein Schritt fällig ist. Eine Zahl, ein Datum oder eine Auswahl aus der Vorschau ist geschützt: Ändert sich der Wert nach der Aufnahme, meldet der Lauf `review_needed` mit einem `hold`, und die zuständige Person prüft den neuen Wert in der App.

Ein E-Mail-Schritt kann außerdem bis zu {{ fact:sequences.max_prompts }} Texte enthalten, die KI für jede Person schreibt. Geben Sie dem Schritt `prompts`. Jeder Eintrag darin hat eine `id`, also eine neue ULID, eine `instruction` und eine `length`, entweder `sentence` oder `paragraph`. Setzen Sie `{{ai.<id>}}` im `body` an die Stelle, an die der Text gehört. Im `subject` wird er abgelehnt, und er nimmt keinen Ersatzwert an. Lassen Sie `prompts` weg, um die Texte des Schritts zu behalten. Einer, den der `body` nicht mehr nennt, wird entfernt. Die KI schreibt jeden Text einmal, wenn der Schritt fällig ist, aus den Fakten des Datensatzes. Eine Vorschau zeigt die Anweisung. Eine Person liest den Text, bevor die E-Mail hinausgeht. Deshalb lässt sich ein Schritt mit dem `mode` `automatic` damit nicht veröffentlichen. In Relaticle Cloud verbraucht jeder Text für jede Person 1 KI-Credit.

Drei Einstellungen von `save-sequence-tool` gelten für die E-Mails einer Sequenz. Mit `one_conversation`, anfangs eingeschaltet, antwortet jede E-Mail auf die vorherige, mit „Re:“ und dem ersten Betreff. `signature`, anfangs eingeschaltet, fügt die Standardsignatur des sendenden Postfachs hinzu. `unsubscribe` wählt den Text des Abmeldelinks: `default`, `short`, `polite` oder `person`. Signatur und Link stehen unter den E-Mails, die ohne Person laufen.

Eine Sequenz kann einen Lauf selbst beenden. `save-sequence-tool` nimmt `exit_on_meeting` und `exit_stages` entgegen, und `get-sequence-tool` listet die wählbaren Phasen unter `exit_stage_options` auf. Eine Antwort in einer Unterhaltung, die mit dem Lauf verknüpft ist, beendet ihn immer. Eine von Relaticle gesendete E-Mail ist von selbst verknüpft. Das gilt auch für eine E-Mail an die Adresse des Laufs, die aus dem verbundenen Postfach der zugewiesenen oder der zuständigen Person gesendet wurde. Sie erfasst außerdem den offenen E-Mail-Schritt als erledigt. Ein so beendeter Lauf meldet `replied`, `meeting_booked` oder `stage_reached`.

Wenn eine E-Mail oder ein Meeting zu einem Lauf gehören kann, pausiert der Lauf und meldet `match_needed` mit einem `match`. Dessen `reason` ist `ambiguous`, `automatic`, `conversation`, `new_email` oder `report`. `new_email` bedeutet, dass die Person eine neue E-Mail geschrieben hat, statt zu antworten. Fragen Sie bei einer Antwort oder einem Meeting nach, ob es dabei um den Lauf ging. `update-sequence-run-tool` nimmt dann `contacted` für Ja an, was den Lauf beendet, oder `resumed` für Nein, womit er an derselben Stelle weiterläuft. Eine mögliche Unzustellbarkeit bestätigt die zuständige Person in der App. Ohne Antwort endet der Lauf nach {{ fact:sequences.listen_days }} Tagen als `finished`. Eine automatische Antwort auf Englisch, die ein Rückkehrdatum nennt, setzt stattdessen `resumes_at`: Der Lauf geht am Tag nach diesem Datum von selbst weiter.

Eine Sequenz kann Datensätze selbst vorschlagen. `save-sequence-tool` nimmt `trigger` an: ein Unternehmen, eine Person oder eine Verkaufschance, die erstellt wird, oder ein Einfachauswahlfeld davon, das zu einer Option wechselt. Dazu kommen wahlweise ein `filter` und die Schalter `imports` und `mailbox`. Änderungen in der App, über die API, über MCP und durch den Assistenten zählen immer. Speichern oder Veröffentlichen schaltet nichts ein. Ein Inhaber oder Admin schaltet den Auslöser in der App für jede veröffentlichte Version ein, und er schlägt nie Datensätze vor, die schon vorher passten. `get-sequence-tool` liefert den Zustand unter `entry` (`none`, `off`, `review`, `automatic`, `fallback` oder `blocked`) und listet unter `entry.proposals` die Datensätze, die auf eine Person warten, jeweils mit dem Grund des Treffers. Ein Auslöser ist `blocked`, wenn niemand, der ihn eingeschaltet hat, noch Datensätze aufnehmen kann. Er schlägt dann nichts vor, bis ein Inhaber oder Admin ihn in der App erneut einschaltet. Ein Vorschlag startet nichts. Um einen zu starten, prüfen Sie den Datensatz in der Vorschau und nehmen ihn wie jeden anderen auf. Das beantwortet den Vorschlag. Kein Tool schaltet einen Auslöser ein oder lässt ihn selbst starten.

Ein E-Mail-Schritt kann so eingestellt werden, dass er ohne Person läuft. Geben Sie ihm den `mode` `draft`, der die E-Mail für den Absender zur Prüfung vorbereitet, oder `automatic`, der sie sendet. Kein Tool kann das erlauben. Nach der Veröffentlichung prüft und aktiviert ein Inhaber oder Admin die Version in der App, und jede für eine Aufnahme zuständige Person erlaubt dort ihr eigenes Postfach. Bis die Version aktiv ist, liefern `save-sequence-tool`, `publish-sequence-tool` und `get-sequence-tool` `automation`, eine `automation_note` und eine `review_url`, die Sie an den Nutzer weitergeben. Einen Eintrag in eine solche Version aufzunehmen oder ihren Lauf fortzusetzen erfordert eine Verbindung mit Zugriff zum Senden von E-Mails, und der Lauf bleibt an diese Verbindung gebunden. Eine Verbindung kann beides nur, wenn ihr eigener Nutzer die für die Aufnahme zuständige Person ist, und ein Schritt dieser Art kann nicht neu zugewiesen werden. Wenn die veröffentlichte Version nur Aufgaben erstellt, während eine frühere Version für Einträge in Arbeit noch aktiviert ist, lautet `automation` `earlier`.

Wenn ein Schritt dieser Art fällig ist und jede Prüfung besteht, erzeugt er genau eine E-Mail, gesendet aus dem Postfach, das bei der Aufnahme gewählt wurde. Mit `draft` meldet der Lauf `approval_needed`, bis dieser Absender genau diese Nachricht in der App genehmigt. Der Absender kann die Nachricht dort vorher bearbeiten, nur für diesen einen Empfänger. Das Ergebnis `skipped` sendet nichts und geht zum nächsten Schritt weiter, außer der Schritt ist erforderlich. Mit `automatic` oder nach der Genehmigung meldet der Lauf `queued`. Er geht erst weiter, wenn die E-Mail als gesendet erfasst ist, gerechnet ab dem Zeitpunkt, zu dem sie wirklich hinausging. `list-sequence-runs-tool` liefert die E-Mail unter `delivery`: ihren `state` (`review`, `queued`, `sending`, `sent`, `failed`, `uncertain` oder `cancelled`), ihren `sender`, ihren `recipient` und den `error` eines fehlgeschlagenen Versands. Den Lauf zu pausieren oder zu stoppen storniert eine E-Mail, die noch in der Warteschlange steht, und nie eine, die schon an den E-Mail-Anbieter übergeben wurde. Wenn eine Prüfung fehlschlägt, wird nichts gesendet und der Lauf meldet `automation_held` mit einem `automation_hold`. Der Grund `send_failed` bedeutet, dass der E-Mail-Anbieter die E-Mail abgelehnt hat: Die zuständige Person behebt, was `delivery.error` nennt, und prüft in der App erneut. Dieselbe E-Mail wird dann für die nächste Sendezeit eingereiht. Der Grund `uncertain` bedeutet, dass der Anbieter die E-Mail angenommen haben kann, ohne es zu bestätigen. Sie wird nie von selbst erneut gesendet. Die zuständige Person sieht im Ordner „Gesendet“ nach und markiert sie dann in der App als gesendet oder sendet sie erneut.

Ein Schritt der Art `note` fügt dem Datensatz des Laufs eine Notiz mit seinem `body` hinzu. Ein Schritt der Art `update` setzt oder leert Felder dieses Datensatzes. Übergeben Sie `entity` (`company`, `people` oder `opportunity`) und `changes` mit `name` und `custom_attributes`, wobei `null` einen Wert leert. Beide Arten laufen im Namen der Person, der die Aufnahme gehört. Die veröffentlichte Version braucht deshalb dieselbe Aktivierung in der App. Sie brauchen kein Postfach, und eine Verbindung braucht keinen Zugriff zum Senden von E-Mails, wenn die Version keine E-Mail sendet. Ein Änderungsschritt überschreibt nie einen Wert, der sich nach dem Start des Laufs geändert hat. Der Lauf meldet dann `automation_held` mit dem Grund `change_conflict`, und `change` listet für jedes Feld den Wert bei der Aufnahme, den jetzigen und den vorgeschlagenen. Nur die Person, der die Aufnahme gehört, bestätigt die Änderung, und zwar in der App. Das Ergebnis `skipped` behält den jetzigen Wert.

`update-sequence-run-tool` nimmt den Befehl `opted_out` an, wenn eine Empfängerperson keine E-Mails mehr möchte. Er setzt die Adresse der Aufnahme auf die Ausschlussliste des Arbeitsbereichs. Kein E-Mail-Schritt, der ohne Person läuft, geht je wieder an diese Adresse, in keiner Sequenz, und eine Erinnerung wird weiterhin zur Aufgabe. Die Aufnahme behält ihren Status, und eine Aufnahme ohne Adresse lehnt den Befehl ab. Eine Empfängerperson kann sich auch über den Link in der E-Mail abmelden, und eine dauerhafte Unzustellbarkeit setzt die Adresse auf die Liste. Eine Adresse, die sich über den Link abgemeldet hat, bleibt darauf. Jede andere Adresse können Inhaber oder Admins in der App entfernen. `list-sequence-runs-tool` meldet `suppressed` für eine solche Adresse. Ein fälliger Schritt an sie wird mit dem Grund `suppressed` angehalten, und `skipped` überspringt ihn, sofern der Schritt nicht erforderlich ist. Ein fälliger Schritt dieser Art für eine Aufnahme ohne Adresse wird mit dem Grund `address` angehalten, und `skipped` überspringt ihn auf dieselbe Weise. `preview-enrollment-tool` meldet `review` für eine gesperrte Adresse, wenn die Version Schritte hat, die ohne Person laufen. Erstellt die Version nur Aufgaben, startet der Eintrag und trägt einen Hinweis unter `notices`. Ein Zustellbericht, der nicht eindeutig sagt, dass die Adresse dauerhaft fehlschlägt, meldet `match_needed`, wie eine unsichere Antwort.

Ein E-Mail-Schritt kann kurz warten, bevor er weitergeht. Der Lauf meldet dann `wait`. Eine Erinnerung meldet nur `ai_text`:

| `wait` | Worauf der Schritt wartet |
|---|---|
| `sync_stale` | Darauf, dass das sendende Postfach seine eingehenden E-Mails synchronisiert, damit eine Antwort den Lauf noch stoppen kann |
| `signals` | Darauf, dass neue eingehende E-Mails auf Antworten geprüft werden |
| `pace` | Darauf, dass er an der Reihe ist. Sequenz-E-Mails verlassen ein Postfach mit mindestens {{ fact:sequences.gap_minutes }} Minuten Abstand, während der Sendezeiten, Folge-E-Mails zuerst |
| `conversation` | Darauf, dass Outlook die frühere E-Mail zuordnet, auf die seine E-Mail antwortet. Nach einem Tag geht sie als neue E-Mail hinaus |
| `outbox_full` | Auf Platz im Postausgang des Absenders |
| `outbox` | Darauf, dass der Postausgang die eingereihte E-Mail sendet |
| `ai_text` | Darauf, dass die KI den Text für diese Person schreibt. Das dauert wenige Minuten |
| `approval` | Darauf, dass der Absender die E-Mail in der App genehmigt |

Alle außer `approval` lösen sich von selbst. Wenn eingehende E-Mails fehlen können, wird der Schritt mit einem Grund angehalten, der mit `sync_` beginnt. `automation_hold.recovery` nennt dann, was die Person, der das Postfach gehört, in der App tut. Bis dahin meldet `preview-enrollment-tool` für diese Person `review`.

Wenn die KI einen Text nicht schreiben konnte, meldet der Lauf `automation_held` mit dem Grund `ai_failed`, oder mit `ai_credits`, wenn der Arbeitsbereich keine KI-Credits mehr hat. `automation_hold.recovery` ist dann `retry_text`. Es wurde nichts gesendet, und ein fehlgeschlagener Text verbraucht keinen Credit. Die zuständige Person prüft in der App erneut, oder `skipped` überspringt den Schritt, sofern er nicht erforderlich ist.

`sequence-report-tool` liefert die Summen einer Sequenz über die Aufnahmen, die die Person sehen darf. `from` und `to` sind der erste und der letzte Tag, als `YYYY-MM-DD`, und beschränken den Bericht auf Aufnahmen, die dazwischen gestartet sind. Ohne sie deckt der Bericht die gesamte Laufzeit der Sequenz ab. `statuses` zählt jede Aufnahme einmal nach ihrem aktuellen Stand: `waiting`, `review`, `paused`, `held`, `failed`, `active` oder `finished`. Die sieben ergeben bei jedem Filter zusammen `runs`, und `opened` zählt die Aufnahmen, die alle Filter zusammen öffnen. `events` zählt erfasste Ergebnisse und nennt, wie viele Aufnahmen eines enthalten: `emails_sent`, `replies`, `contacts_made`, `meetings`, `opt_outs` und `bounces`. `exits` teilt die beendeten Aufnahmen danach auf, warum sie endeten. `contacts_made` zählt, wie oft eine Person protokolliert hat, dass sie den Empfänger erreicht hat. Das beendet den Lauf auch als `contacted`. Ein Ende ist kein Erfolg. Jede Summe enthält `criteria`. Übergeben Sie sie an `list-sequence-runs-tool`, um die Aufnahmen dahinter zu bekommen. Aufnahmen ohne verantwortliche Person stehen unter dem Wert `none` für `owner`.

Der Bericht liefert auch Raten, jeweils als `count` von `of`. Sie zählen Personen. Eine Person mit mehreren Aufnahmen zählt also einmal.

| Feld | Was es enthält |
|---|---|
| `reply_rate` | Die Personen, die geantwortet haben, von denen, die eine E-Mail bekommen haben. `null`, solange kein Postfach verbunden ist, weil dann keine Antwort gefunden werden kann. Lesen Sie das nie als 0 % |
| `contact_rate` | Die Personen, deren Lauf als `contacted`, `replied` oder `meeting_booked` endete, von denen, die gestartet sind |
| `steps` | Für jeden Schritt die Personen, die ihn erreicht haben, die gesendeten E-Mails und die Antwortrate. Eine Antwort gehört zur letzten E-Mail, die vor ihr gesendet wurde |
| `owners` | Für jede zuständige Person die Aufnahmen und beide Raten |
| `weeks` | Die Personen, die in jeder Woche gestartet sind, benannt nach dem Montag, und wie viele von ihnen geantwortet haben |
| `deleted` | Die Aufnahmen, deren Eintrag oder Person gelöscht wurde. Keine andere Zahl enthält sie |

### E-Mail

Diese Tools erscheinen nur für eine Verbindung, die E-Mail-Zugriff erhalten hat. Die Lese-Tools zeigen die synchronisierten E-Mails, die ihr Benutzer sehen darf, in der Freigabestufe, die der Inhaber des Postfachs gewählt hat, dazu die eigenen Entwürfe und den Postausgang des Benutzers. Die Tools für Postfächer, Entwürfe, Senden und Postausgang arbeiten mit den eigenen Postfächern und E-Mails des Benutzers.

Die beiden Lese-Tools brauchen Lesezugriff. Das Postfach-Tool erscheint für eine Verbindung, die entwerfen oder senden darf, und die drei Entwurfs-Tools für eine, die entwerfen darf. Die Tools zum Senden, Abbrechen, Neu-Terminieren und Wiederholen brauchen die Berechtigung zum Senden und eine Rolle, die über einen Assistenten senden darf. Ein terminiertes Senden erfolgt nie früher als die Haltefrist. Eine E-Mail geht an höchstens {{ fact:mcp.email_max_recipients }} Empfänger insgesamt, über An, CC und BCC zusammen. Ein Benutzer kann bis zu {{ fact:mcp.email_max_due }} Assistenten-E-Mails haben, die in den nächsten 24 Stunden versendet werden. Später eingeplante E-Mails zählen nicht zu diesem Limit.

Eine eingeplante E-Mail bleibt an die Verbindung gebunden, die sie eingeplant hat. Sie wird nicht gesendet, wenn diese Verbindung bis zur Sendezeit widerrufen, gelöscht oder abgelaufen ist. Dasselbe gilt, wenn die Rolle ihres Benutzers das Senden über einen Assistenten nicht mehr erlaubt. Sie wartet dann mit dem Grund im Postausgang unter **Fehlgeschlagen**.

{{ fact:mcp.tools.email }}

### Dateien

{{ fact:mcp.tools.files }}

Uploads bleiben 24 Stunden ausstehend. Speichern Sie einen Eintrag, dessen Rich-Text-Inhalt die Datei einbettet, wird die Datei zugeordnet. Nicht zugeordnete Dateien werden gelöscht.

## Einträge auflisten und schreiben

Die Listen-Tools der Entitäten nehmen `filter`, `sort`, `include`, `fields`, `compact_links`, `per_page` (Standard 15, Maximum 25) und `page` entgegen. `sort` ist ein Objekt mit `field` und `direction` (`asc` oder `desc`). `include` nennt verknüpfte Einträge oder Beziehungszähler. Eine To-many-Beziehung liefert höchstens 10 Einträge pro Element, die neuesten zuerst, und `relationship_meta` nennt die Gesamtzahl. Ein Listen-Tool lehnt jedes andere Argument ab. Um Einträge über alle Entitäten hinweg nach Wörtern zu finden, nutzen Sie das Tool `search`.

Für eine kürzere Liste verwenden Sie `"fields": ["name", "custom_attributes.amount"]`. IDs, URLs und angeforderte Zähler bleiben erhalten. Fehlt der Betrag, erhalten Sie `null`. Mit `compact_links` auf `true` sehen Sie bei verknüpften Einträgen nur ID und Namen, bei Verkaufschancen auch die Phase. Ohne beide Optionen erhalten Sie alle Details.

`sort` nimmt ein natives Feld oder ein benutzerdefiniertes Attribut, das einen Wert hält. Ein Feld, das eine Liste hält, etwa E-Mail, Telefon, Link oder Tags, lässt sich nicht sortieren.

Listenantworten enthalten `page`, `per_page`, `total`, `has_more` und `next_page`. Die Tools zum Erstellen und Aktualisieren akzeptieren `custom_attributes` als Schlüssel-Wert-Paare. Ein Schreibvorgang speichert eine Telefonnummer in E.164-Form, eine Domain als reinen Host und einen Zeitpunkt mit Uhrzeit als seinen UTC-Zeitpunkt. Ein Datum ohne Uhrzeit, das in ein Attribut vom Typ Datum und Uhrzeit geschrieben wird, wird als Beginn dieses Tages in der Zeitzone des Token-Benutzers gespeichert. Eine Uhrzeit ohne Offset wird weiterhin als UTC gelesen.

Ein Verweis-Attribut nimmt eine Liste von Eintrags-IDs an, und die Liste ersetzt alle Verknüpfungen des Attributs. Übergeben Sie die ganze Liste. `[]` oder `null` entfernt alle Verknüpfungen. Manche Verknüpfungen erlauben, dass ein Eintrag nur zu einem anderen Eintrag gehört. Ein Eintrag, den schon ein anderer Eintrag hält, schlägt mit dem Namen dieses Eintrags fehl. Um den Eintrag zu verschieben, übergeben Sie `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Einträge filtern

Übergeben Sie `filter` an ein Listen-Tool, um die zurückgegebenen Einträge einzugrenzen. Ein Filter ist ein JSON-Objekt. Die [REST-API](/de/developers/rest-api) und Rela, der integrierte KI-Assistent, lesen denselben Filter.

Jeder Schlüssel in einem Filter ist einer von diesen:

| Schlüssel | Bedeutung |
|---|---|
| `$and`, `$or`, `$not` | Logik |
| `$eq`, `$in`, `$contains` und die übrigen Operatoren | Eine Prüfung des Feldes oder der Beziehung, in der sie stehen |
| Ein natives Feld wie `name` oder `created_at` | Eine Bedingung für eine der eigenen Spalten des Eintrags |
| Eine Beziehung wie `company` oder `assignees` | Eine Bedingung für verknüpfte Einträge |
| `custom_attributes` | Bedingungen für Ihre benutzerdefinierten Attribute, nach Attributcode geordnet |
| Ein Unterfeld wie `domain` | Ein Teil eines E-Mail- oder Link-Werts |

Ein Schlüssel, der mit `$` beginnt, ist ein Schlüsselwort. Jeder andere Schlüssel ist ein Name. Es gibt keine Kurzschreibweise: `{"stage": "Won"}` ist ein Fehler, ebenso ein Operator ohne sein `$`.

Native Felder und Beziehungen stehen auf der obersten Ebene. Benutzerdefinierte Attribute stehen unter `custom_attributes`, sodass ein benutzerdefiniertes Attribut mit dem Code `name` nie mit dem nativen `name` kollidiert.

### Native Felder und Beziehungen

| Entität | Filternamen |
|---|---|
| Unternehmen | Native Felder `name`, `created_at`, `updated_at`, `creation_source`. Eintragsbeziehungen `people`, `opportunities`. Mitgliedsbeziehungen `creator`, `accountOwner`. |
| Personen | Native Felder `name`, `created_at`, `updated_at`, `creation_source`. Eintragsbeziehung `company`. Mitgliedsbeziehung `creator`. |
| Verkaufschancen | Native Felder `name`, `created_at`, `updated_at`, `creation_source`, `stale_days`, `is_open`. Eintragsbeziehungen `company`, `contact`, `tasks`, `notes`. Mitgliedsbeziehung `creator`. |
| Aufgaben | Native Felder `title`, `created_at`, `updated_at`, `creation_source`, `assigned_to_me`, `is_open`, `company_history`. Eintragsbeziehungen `companies`, `people`, `opportunities`. Mitgliedsbeziehungen `creator`, `assignees`. |
| Notizen | Native Felder `title`, `created_at`, `updated_at`, `creation_source`, `company_history`. Eintragsbeziehungen `companies`, `people`, `opportunities`. Mitgliedsbeziehung `creator`. |

`is_open` akzeptiert `{"$eq": true}` oder `{"$eq": false}`. Einträge ohne Phase oder Status gelten als offen. Für Verkaufschancen muss eine Phase als gewonnen markiert sein.

Offene Verkaufschancen ohne offene Aufgabe finden Sie mit `{"is_open":{"$eq":true},"$not":{"tasks":{"is_open":{"$eq":true}}}}`. Derselbe `filter` liefert mit `aggregate-opportunities-tool` Anzahl und Beträge über alle Seiten. Die Übersicht zählt offene Verkaufschancen ohne offene Aufgabe und solche ganz ohne Aufgaben oder Notizen. Nur direkte Verknüpfungen zählen.

Bei Aufgaben und Notizen findet `companies` direkte Verknüpfungen. Mit `{"company_history":{"$in":["01J8Z4Y6T5Q2M9N3B7K1W0X8VD"]}}` und einer Unternehmens-ID beziehen Sie auch Personen und Verkaufschancen des Unternehmens ein. Jeder Treffer erscheint einmal mit seinen direkten Verknüpfungen.

`name` und `title` nehmen die Textoperatoren. `created_at` und `updated_at` nehmen die Operatoren für Datum und Uhrzeit. Ein Datumsoperand ist `YYYY-MM-DD` oder ein ISO-8601-Zeitpunkt wie `2026-10-01T09:30:00Z`, jedes andere Format ist ein Fehler. Ein Zeitpunkt mit Offset, etwa `2026-10-01T13:00:00+05:00`, wird als derselbe Zeitpunkt in UTC gelesen. Ein Datum ohne Uhrzeit deckt bei diesen Feldern und bei einem benutzerdefinierten Feld vom Typ Datum und Uhrzeit den ganzen Tag in der Zeitzone des Token-Benutzers ab, die das Identitäts-Tool zurückgibt. `creation_source` ist eine Einzelauswahl mit den Werten `web`, `sample`, `import`, `api`, `mcp`, `chat`, `mailbox`, `system` und `sequence`. `stale_days` findet Verkaufschancen nach ganzen Tagen ohne Aktivität, wie in `{"$gte": 30}`. `assigned_to_me` nimmt `{"$eq": true}`.

### Bedingungen kombinieren

- Schlüssel in einem Objekt werden mit UND verknüpft.
- `$or` nimmt eine Liste von Bedingungsobjekten und liefert Einträge, die zu mindestens einem davon passen.
- `$and` nimmt ebenfalls eine Liste. Nutzen Sie es, wenn ein Objekt zwei `$or`-Schlüssel bräuchte.
- `$not` nimmt ein Bedingungsobjekt. Es liefert jeden Eintrag, den dieses Objekt nicht liefert, auch Einträge, bei denen das Feld leer ist.
- Eine leere `$and`- oder `$or`-Liste, ein leeres `$not`-Objekt und ein leerer Beziehungsknoten sind Fehler. Ein leerer Filter bedeutet: kein Filter.

### Über eine Beziehung filtern

Ein Beziehungsknoten enthält dieselbe Filtergrammatik, angewendet auf die verknüpften Einträge. Die Namen darin gehören zur verknüpften Entität.

- Eintragsbeziehungen nehmen `$in`, `$not_in` (Eintrags-IDs) und `$is_empty` oder Bedingungen für den verknüpften Eintrag.
- Mitgliedsbeziehungen nehmen `$in`, `$not_in` (Mitglieds-IDs) und `$is_empty`. Namen und E-Mail-Adressen von Mitgliedern lassen sich nicht filtern. Wer den Arbeitsbereich verlassen hat, zählt als kein Mitglied, sodass ein Eintrag, den diese Person erstellt hat, zu `{"creator": {"$is_empty": true}}` passt.
- Eine To-many-Beziehung passt, wenn mindestens ein verknüpfter Eintrag passt. Jede Bedingung in einem Beziehungsknoten gilt für denselben verknüpften Eintrag. Um Einträge ohne Verknüpfung zu finden, fassen Sie den Knoten in `$not`.
- Beziehungen lassen sich höchstens 2 Ebenen tief verschachteln, etwa `company` und dann `people`.

### Operatoren nach Feldtyp

Native Felder nehmen die Operatoren des Feldtyps, dem sie entsprechen. `$is_empty` nimmt `true` oder `false`.

| Feldtyp | Operatoren |
|---|---|
| Einzelauswahl (Auswahl, Status, Optionsfeld, Umschaltflächen), `creation_source` | `$eq`, `$in`, `$not_in`, `$is_empty` |
| Mehrfachauswahl (Mehrfachauswahl, Checkbox-Liste), Tags | `$has_any`, `$has_none`, `$is_empty` |
| Eintrag, Beziehung | `$has_any`, `$has_none`, `$contains`, `$is_empty` |
| E-Mail, Telefon, Link, Domain | `$has_any`, `$has_none`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Text | `$eq`, `$in`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Zahl, Währung, Datum, Datum und Uhrzeit | `$eq`, `$gt`, `$gte`, `$lt`, `$lte`, `$is_empty` |
| Checkbox, Schalter | `$eq`, `$is_empty` |

E-Mail- und Link-Felder nehmen außerdem ein Unterfeld `domain` mit `$in` und `$not_in`. Es gleicht die Domain jedes Werts ab, sodass `{"domain": {"$in": ["canva.com"]}}` jede Adresse bei `canva.com` findet. Eine Domain ist ein reiner Host. Ein Pfad, Benutzer oder Port ist ein Fehler.

Felder vom Typ Langer Text, Rich-Text und Farbe nehmen keinen Filter. Ein älteres verschlüsseltes oder ein inaktives Feld ebenso wenig.

### Wie Werte abgeglichen werden

- Auswahlwerte nehmen das Optionslabel oder seine ID. Ein unbekanntes Label liefert einen Fehler mit den gültigen Labels. Ein mehrdeutiges Label verlangt die Options-ID.
- E-Mail- und Link-Werte werden ohne Beachtung der Groß- und Kleinschreibung abgeglichen. Ein Link passt außerdem mit oder ohne Schema, sodass `acme.com/team` auch `https://acme.com/team` findet.
- Domain-Werte werden als reiner Host oder als vollständige URL abgeglichen, mit oder ohne `www.`, sodass `https://www.acme.com/about` `acme.com` findet.
- Telefonwerte werden in jedem Format abgeglichen. Ein Telefonoperand braucht eine Landesvorwahl, etwa `+1 415 555 0100`. Ein Operand ohne Vorwahl liefert den Fehler `phone_number needs a country code, for example +1 415 555 0100.`
- Tags passen auf den exakt gespeicherten Wert.
- Ein Eintrags- oder Beziehungsfeld nimmt die IDs der Einträge, mit denen es verknüpft ist. `$contains` darauf trifft einen Teil des Namens eines verknüpften Eintrags.
- `$contains`, `$starts_with` und `$ends_with` ignorieren die Groß- und Kleinschreibung. Bei einem Feld mit mehreren Werten passen sie, wenn irgendein Wert passt. Sie vergleichen den Operanden, wie getippt, mit dem Wert, wie gespeichert. Eine Telefonnummer wird als `+14155550100` gespeichert, eine Durchwahl als `;ext=12` und ohne Leerzeichen, sodass `+1415` passt und `+1 415` nicht. Ein Link behält ein Schema nur, wenn eines getippt wurde, sodass `https://acme` zu `https://acme.com/team` passt und `acme` nicht. Eine Domain wird als reiner Host gespeichert, ohne Schema oder `www.`.
- Bei einem Textfeld vergleichen `$eq` und `$in` den ganzen Wert, einschließlich Groß- und Kleinschreibung.
- `$not_in` und `$has_none` passen auch auf Einträge, bei denen das Feld leer ist.
- Die Verknüpfung eines Eintragsfelds mit einem gelöschten Eintrag zählt als keine Verknüpfung.

### Filterlimits

Ein Filter enthält höchstens 20 Bedingungen, gezählt wird jeder Operator in jeder Tiefe. Er verschachtelt `$and`, `$or` und `$not` höchstens 3 Ebenen tief und Beziehungen höchstens 2 Ebenen tief. Eine Liste enthält höchstens 100 Werte.

### Beispiele

Verkaufschancen im Wert von mindestens 10.000, die in Proposal/Price Quote oder Negotiation/Review stehen. Die Bedingung außerhalb von `$or` wird mit UND mit ihm verknüpft.

```json
{
  "custom_attributes": {"amount": {"$gte": 10000}},
  "$or": [
    {"custom_attributes": {"stage": {"$eq": "Proposal/Price Quote"}}},
    {"custom_attributes": {"stage": {"$eq": "Negotiation/Review"}}}
  ]
}
```

Verkaufschancen bei Unternehmen, bei denen der Schalter `icp` an ist. `company` ist eine Beziehung, ihr Knoten enthält also Bedingungen für das Unternehmen, auch für dessen benutzerdefinierte Attribute.

```json
{"company": {"custom_attributes": {"icp": {"$eq": true}}}}
```

Personen mit einer E-Mail-Adresse bei einer Domain. Bei einem Link-Feld funktioniert es genauso.

```json
{"custom_attributes": {"emails": {"domain": {"$in": ["canva.com"]}}}}
```

Phasenlabels und Attributcodes gehören zu Ihrem Arbeitsbereich. Rufen Sie `get-crm-schema-tool` auf, um Ihre zu lesen.

### Das Filtervokabular lesen

`get-crm-schema-tool` liefert `filterable_fields` für einen Entitätstyp. Es hat drei Teile:

- Jedes native Feld und jede Beziehung mit Namen, mit `type`, `operators` und einem `example`. Beziehungen ergänzen die verknüpfte `entity`. `creation_source` ergänzt seine `values`. Beziehungen und berechnete Filter ergänzen einen `operand`, der angibt, was sie akzeptieren.
- `types` ordnet jedem in Ihrem Arbeitsbereich vorhandenen Typ benutzerdefinierter Attribute seine `operators`, seine Regel `matching`, seine Regel `partial_matching`, falls er eine hat, und seine `sub_fields` zu. Ein Typ, dessen Werte Sie frei tippen, trägt außerdem ein `example`, und ein Auswahltyp trägt es am Feld.
- `custom_attributes` listet jedes filterbare benutzerdefinierte Attribut mit Code, `name` und `type` auf. Ein Auswahlfeld trägt außerdem seine `options` und ein daraus gebautes `example`.

### Filterfehler

Ein ungültiger Filter liefert einen Fehler, der den zu korrigierenden Teil nennt. Ein unbekannter Code eines benutzerdefinierten Attributs liefert zum Beispiel `"stagee" is not a filterable custom attribute on opportunity. Available: amount, close_date, stage.` Ein bloßer Operator liefert `Operators start with $. Use $eq.`

Die flachen Namen des früheren Filters gibt es nicht mehr. Innerhalb von `filter` liefern Schlüssel wie `search`, `created_after`, `company_id` und `assignee_ids` einen Fehler, der den Ersatz nennt, zum Beispiel `company_id was replaced. Use company (or companies) with $in.` Dieselben Namen neben `filter` gesendet liefern diesen Fehler ebenfalls.

{#schema-resources}
## Schema-Ressourcen

Der Server stellt fünf Schema-Ressourcen bereit, die die Felder jeder Entität beschreiben, einschließlich der benutzerdefinierten Attribute, die Ihr Arbeitsbereich eingerichtet hat, dazu eine Zusammenfassungs-Ressource:

| Ressourcen-URI | Beschreibung |
|---|---|
| `relaticle://schema/company` | Felder und benutzerdefinierte Attribute von Unternehmen |
| `relaticle://schema/people` | Felder und benutzerdefinierte Attribute von Personen |
| `relaticle://schema/opportunity` | Felder und benutzerdefinierte Attribute von Verkaufschancen |
| `relaticle://schema/task` | Felder und benutzerdefinierte Attribute von Aufgaben |
| `relaticle://schema/note` | Felder und benutzerdefinierte Attribute von Notizen |
| `relaticle://summary/crm` | Anzahl der Einträge, die Pipeline nach Phase, offene Verkaufschancen ohne offene Aufgabe oder ganz ohne Aufgaben und Notizen und der Status der Aufgaben |

Die Unterstützung für Ressourcen unterscheidet sich je nach MCP-Client. Nutzen Sie `get-crm-schema-tool` vor dem Schreiben eines benutzerdefinierten Attributs (Custom Attribute), wenn Ihr Client Ressourcen nicht automatisch bereitstellt.

## Prompt CRM Overview

Der Server enthält einen eingebauten Prompt, `crm-overview-prompt`. Er gibt dem Agenten eine Momentaufnahme des Arbeitsbereichs: die Anzahl der Einträge je Entität sowie die zuletzt erstellten Unternehmen und Personen.

## Beispiel-Prompts

Probieren Sie nach dem Verbinden diese in Ihrem KI-Assistenten aus:

- „Liste alle meine Unternehmen auf“
- „Erstelle ein neues Unternehmen namens Acme Corp“
- „Zeige mir die Personen bei Unternehmen X“
- „Erstelle eine Aufgabe, um nächste Woche bei John nachzufassen“
- „Gib mir einen Überblick über mein CRM“
- „Ändere den Namen von Unternehmen X in Y“
- „Lösche die Aufgabe mit der ID abc-123“

## Fehlerbehebung

### Unauthorized oder Fehler 401

Das Token ist falsch, abgelaufen oder gelöscht, und der Server antwortet mit `{"message":"Unauthenticated."}`. Erstellen Sie über **Zugriffstoken** in Ihrem Avatar-Menü ein neues und tragen Sie es im Client ein.

### Invalid ability provided

Dem Token fehlt die Berechtigung, die das Tool braucht, etwa **Löschen** für ein Lösch-Tool. Öffnen Sie **Zugriffstoken** in Ihrem Avatar-Menü, klicken Sie in der Zeile des Tokens auf **Berechtigungen bearbeiten** (das Schloss-Symbol) und setzen Sie den Haken.

### Keine Daten zurückgegeben

Der MCP-Server beschränkt alle Daten auf den Arbeitsbereich, der zu Ihrem Token gehört. Stellen Sie sicher, dass das Token für den richtigen Arbeitsbereich erstellt wurde und dass der Arbeitsbereich Daten enthält.

### Verbindung verweigert

Prüfen Sie, ob der Client auf `{{ fact:mcp.url }}` zeigt.

### Benutzerdefinierte Attribute werden nicht angezeigt

Benutzerdefinierte Attribute gelten pro Arbeitsbereich. Wenn Sie sie nicht sehen, prüfen Sie, ob sie für Ihren Arbeitsbereich unter **Einstellungen > Benutzerdefinierte Attribute** eingerichtet sind. Rufen Sie dann `get-crm-schema-tool` für den Entitätstyp auf.

## Limits und was nicht geht

| Limit | Detail |
|---|---|
| Tool-Anfragen | {{ fact:mcp.limits }} pro Minute und authentifiziertem Benutzer. Bei Relaticle Cloud erhöhen Tarife mit höheren API-Limits das Limit um denselben Faktor |
| OAuth-Anmeldeendpunkte | 20 pro Minute und IP-Adresse |
| Einträge pro Seite | 25, und 15, wenn `per_page` fehlt |
| Filtergröße | 20 Bedingungen, 3 Logikebenen, 2 Beziehungsebenen und 100 Werte in einer Liste |
| Verweis-Attribut | {{ fact:links.max_ids }} Eintrags-IDs in einem Wert |
| E-Mail-Empfänger | {{ fact:mcp.email_max_recipients }} insgesamt über An, CC und BCC |
| Fällige Assistenten-E-Mails | {{ fact:mcp.email_max_due }} pro Benutzer innerhalb der nächsten 24 Stunden |
| Ausstehende Uploads | Nach 24 Stunden gelöscht, wenn kein Eintrag sie zuordnet |
| Meetings | Nicht verfügbar |
