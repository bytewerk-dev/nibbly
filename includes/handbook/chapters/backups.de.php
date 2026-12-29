<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Du kannst einzelne Stände oder mehrere Inhalte gemeinsam sichern.</p>
</div>
<div class="hb-cards">
  <div class="hb-card"><h4>Backups einer Seite oder eines Beitrags</h4><p>Bei jedem Speichern sichert nibbly den vorherigen Stand. Standardmäßig bleiben die letzten 30 Stände je Seite und Sprache oder je Beitrag erhalten.</p></div>
  <?php if ($hb->isAdmin): ?><div class="hb-card"><h4>Website-Backup</h4><p>Als ZIP für die gesamte Website oder für redaktionelle Inhalte, auf Wunsch mit Medien.</p></div><?php endif; ?>
</div>

<h3>Älteren Stand einer Seite oder eines Beitrags zurückholen</h3>
<ol class="hb-steps">
  <li><span>Öffne die Seite oder den Beitrag auf der Website. Gibt es Backups, steht mittig in der Leiste ein Auswahlfeld mit Datum und Uhrzeit.</span></li>
  <li><span>Wähl den gewünschten Stand und klick auf <?php echo $hb->bar('Übernehmen'); ?>.</span></li>
  <li><span>Nach der Rückfrage lädt die Seite mit dem alten Stand neu. Der bisherige Stand wird vorher selbst als Backup gesichert, du kannst also jederzeit zurück.</span></li>
</ol>
<div class="hb-prose">
  <p>Im Dashboard findest du dieselben Backups im Inhaltseditor einer Seite und in der Seitenleiste des Beitragseditors, mit <?php echo $hb->ui('Ansehen'); ?> zum Vergleichen vorab.<?php if ($hb->module('menus') && $hb->isAdmin): ?> Menüs und Footer haben ihre eigenen Sicherungen, siehe <?php echo $hb->ref('menus'); ?>.<?php endif; ?></p>
</div>

<h3>Einen Seitenstand behalten</h3>
<ol class="hb-steps">
  <li><span>Öffne die gewünschte Sprachversion der Seite im Inhaltseditor. Such unter <?php echo $hb->ui('Backups'); ?> den Stand anhand von Datum und Uhrzeit. Mit <?php echo $hb->ui('Ansehen'); ?> kannst du den Inhalt prüfen.</span></li>
  <li><span>Klick beim gewünschten Stand auf das Lesezeichensymbol <?php echo $hb->ui('Stand behalten'); ?>. Gib ihm bei Bedarf eine Bezeichnung wie „Vor dem Relaunch“ und klick auf <?php echo $hb->ui('Speichern'); ?>. Der Stand bleibt zusätzlich zu den automatisch aufbewahrten Versionen erhalten.</span></li>
  <li><span>Um die Bezeichnung zu ändern, öffne am selben Stand <?php echo $hb->ui('Schutz bearbeiten'); ?>. Wählst du dort <?php echo $hb->ui('Schutz aufheben'); ?>, gilt für diesen Stand bei der nächsten Bereinigung wieder die normale Aufbewahrungsregel.</span></li>
</ol>

<?php if ($hb->isAdmin): ?>
<h3>Aufbewahrung von Seitenständen</h3>
<p>Öffne im Dashboard <?php echo $hb->ui('Backup'); ?> und klappe <?php echo $hb->ui('Aufbewahrung von Seitenständen'); ?> auf. Die Regel gilt für die ganze Website. Jede Seite, Unterseite und Sprachversion hat ihren eigenen Verlauf.</p>
<dl class="hb-fields">
  <div><dt>Die letzten Stände</dt><dd>Die neuesten ungeschützten Stände bleiben erhalten. Standardmäßig sind es 30. In der Auswahlliste siehst du die für deine Website eingestellte Anzahl.</dd></div>
  <div><dt>Zeitlich gestaffelt</dt><dd>Die letzten fünf ungeschützten Stände bleiben erhalten. Hinzu kommt jeweils der jüngste ungeschützte Stand aus den letzten sieben Tagen, vier Kalenderwochen, zwölf Monaten und zwei Jahren mit Änderungen. Ein Stand kann zugleich Tages-, Wochen- und Monatsstand sein. Zeiträume ohne Änderungen belegen keinen Platz.</dd></div>
</dl>
<p>Wähle eine Regel und dann unter <?php echo $hb->ui('Vorschau für eine Seite'); ?> eine Seite mit Backups. Die Liste zeigt für jeden vorhandenen Stand, ob er bleibt oder zur Bereinigung vorgesehen ist. Mit <?php echo $hb->ui('Speichern'); ?> übernimmst du die Regel. Erst wenn die jeweilige Seite wieder gespeichert wird, kommt der bisherige Seitenstand als Backup hinzu und nibbly bereinigt ihren Verlauf.</p>

<h3>Website-Backup</h3>
<?php echo $hb->shot('backups.webp', 'Bereich Backup mit Backup erstellen, Wiederherstellen und gespeicherten Backups', '<b>Backup.</b> Oben erstellen und wiederherstellen, darunter die gespeicherten Backups und der Zeitplan.'); ?>
<dl class="hb-fields">
  <div><dt>Vollständige Website</dt><dd>Die Vorauswahl für Updates und Umzüge. Prüfe vor dem Erstellen die Dateizahl und Datenmenge. Nach dem Download bleibt das ZIP auf dem Server. Manuelle Sicherungen bleiben erhalten, bis du sie löschst.</dd></div>
  <div><dt>Redaktionelle Inhalte</dt><dd>Wähle dieses Profil vor Textänderungen. Es umfasst unterstützte Seiten, Beiträge und gemeinsame Inhalte wie Menüs, Personen und Veranstaltungen. Formulare, Eingänge, Konten, Einstellungen, Vorlagen und individuelle Erweiterungen bleiben außen vor. Prüfe Hinweise auf ausgelassene Dateien, etwa Seiten mit Passwortschutz.</dd></div>
  <div><dt>Medien einschließen</dt><dd>Ist zunächst aktiv. Damit kannst du auch gelöschte Bilder, Originale, Varianten und Dokumente zurückholen. Ohne Medien bleiben alle Mediendateien und ihre Metadaten am Ziel unverändert. Prüfe vorab, ob die benötigten Bilder dort vorhanden sind.</dd></div>
  <div><dt>Redaktion wiederherstellen</dt><dd>Wähle eine gespeicherte Sicherung oder lade ein eigenes, vertrauenswürdiges ZIP hoch. Prüfe neue und geänderte Dateien sowie fehlende Verweise. Standardmäßig bleiben später hinzugefügte Dateien erhalten. Würden Einträge in Sammeldateien entfallen, stoppt dieser Modus.</dd></div>
  <div><dt>Exakten Stand prüfen</dt><dd>Diese zweite Vorschau zeigt, was entfällt. Sie gilt für alle unterstützten Inhalte des Profils. Prüfe besonders die Liste der Löschungen und die Sammeldateien. Bestätige das Kontrollkästchen nur, wenn du auch spätere Ergänzungen entfernen möchtest. Mit Medien betrifft das auch zusätzliche Bilder, Dokumente und aktive Metadaten. Ohne Medien bleiben sie erhalten. Ausgelassene Dateien und Papierkörbe sind ausgenommen.</dd></div>
  <div><dt>Staging und Live</dt><dd>Speichere unter Redaktionelle Inhalte → Automatische Backups vor dem Sichern auf beiden Websites dieselbe Projektkennung. Die Automatik kann aus bleiben. Sichere auf der Quelle und lade das ZIP am Ziel hoch. Die Kennung muss beim Wiederherstellen weiterhin passen. Ohne Projektkennung bleibt das Archiv an die ursprüngliche Website gebunden. Nibbly-Version, Sprachen und Vorlagen müssen zusammenpassen. Absolute Links bleiben unverändert.</dd></div>
  <div><dt>Bestätigen</dt><dd>Bestätige die Vorschau innerhalb von fünf Minuten. Bei Uploads wird das ZIP erneut übertragen. Vor Änderungen entsteht eine manuelle Vollsicherung. Ganze Dateien werden ersetzt. Prüfe anschließend die betroffenen Seiten und bewahre die angezeigte Sicherheitskopie auf.</dd></div>
  <div><dt>Vollarchiv wiederherstellen</dt><dd>„Vollständig“ ersetzt auch Programmdateien. „Nur Inhalte“ aus einem Vollarchiv kann Konten, Einstellungen, Eingänge und Vorlagen ersetzen und fehlende Seiten und Beiträge löschen. Sichere private Dateien außerhalb der Website getrennt, darunter externe KI-Schlüssel und Zugangsdaten des Hosters. Stelle sie bei einem Umzug separat bereit.</dd></div>
  <div><dt>Automatische Backups</dt><dd>Die Redaktionsplanung ist zunächst aus. Wähle Medien, Abstand in Tagen, Aufbewahrung und Speichergrenze separat. Der vorhandene Cron-Aufruf prüft zuerst die Vollsicherung.</dd></div>
  <div><dt>Externe Kopien</dt><dd>Wähle und speichere für die Redaktion separat die gewünschten aktiven Ziele. Die Auswahl gilt für manuelle und automatische Uploads. Unterstützt sind Dropbox, Google Drive, OneDrive, FTP/FTPS, SFTP/SCP, S3 und WebDAV. Verwende verschlüsselte Verbindungen und lege bei WebDAV den angezeigten Unterordner vorher an. Die Aufbewahrung externer Redaktionsarchive verwaltest du beim Anbieter.</dd></div>
  <div><dt>Speicherorte aktualisieren</dt><dd>Damit prüfst du die aktivierten Ziele und siehst auch Sicherungen, die nur noch extern liegen. Das Häkchen bedeutet, dass die Datei beim letzten Abgleich aufgelistet war. Ein Fragezeichen steht für eine ausstehende Prüfung, ein Ausrufezeichen für einen Fehler oder Namenskonflikt.</dd></div>
  <div><dt>Kopien übertragen</dt><dd>Mit ↑ lädst du gezielt eine fehlende Kopie hoch. Mit ↓ holst du ein ZIP auf den Nibbly-Server. „Herunterladen“ speichert es auf deinem Gerät. Bei einer rein externen Sicherung wählst du zuerst die Quelle. Die Wiederherstellung bestätigst du gesondert. Der Papierkorb in der Liste löscht nur die lokale Kopie.</dd></div>
  <div><dt>Automatischer Upload</dt><dd>Wähle die Regel für jedes Profil einzeln. Standardmäßig erhält jedes aktivierte und für das Profil ausgewählte Ziel eine Kopie. Bei „Hauptziel mit Reserve“ wird die Reserve nur bei einem Fehler verwendet. „Nur lokal“ lässt manuelle Übertragungen weiterhin zu.</dd></div>
</dl>
<?php echo $hb->note('Vorsicht', 'Ganz unten im Bereich Backup steht „Komplett-Reset“. Er löscht die ganze Website und lässt sich nicht rückgängig machen. Lade vorher ein aktuelles Backup herunter.'); ?>
<?php endif; ?>
