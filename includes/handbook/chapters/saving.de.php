<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Im Bearbeitungsmodus stehen oben in der Leiste vier Werkzeuge. Änderungen an Texten, Bildern und Links sind erst nach dem Speichern online. Bis dahin siehst nur du sie.</p>
</div>
<dl class="hb-fields">
  <div><dt><?php echo $hb->icon('undo', 'Rückgängig'); ?> <?php echo $hb->icon('redo', 'Wiederholen'); ?></dt><dd>Rückgängig und Wiederholen, Schritt für Schritt. Tastatur: <?php echo $hb->key('⌘ Z', 'Strg Z'); ?> und <?php echo $hb->key('⌘ ⇧ Z', 'Strg ⇧ Z'); ?>. Solange du in einem Text tippst, wirken die Tasten nur auf diesen Text.</dd></div>
  <div><dt><?php echo $hb->bar('Abbrechen'); ?></dt><dd>Verwirft alle Änderungen seit dem letzten Speichern, ohne Rückfrage, und lädt die Seite neu.</dd></div>
  <div><dt><?php echo $hb->bar('Speichern', 'save', 'check'); ?></dt><dd>Speichert und lässt den Bearbeitungsmodus an. Gut zwischendurch, bei längeren Arbeiten. Tastatur: <?php echo $hb->key('⌘ S', 'Strg S'); ?>.</dd></div>
  <div><dt><?php echo $hb->bar('Speichern & Beenden', 'primary', 'check'); ?></dt><dd>Speichert und zeigt die Seite wieder so, wie Besucher sie sehen.</dd></div>
</dl>
<?php echo $hb->shot('undo.webp', 'Leiste im Bearbeitungsmodus nach einer Änderung; Rückgängig, Abbrechen und die Speichern-Buttons sind markiert', '<b>Nach einer Änderung.</b> Rückgängig ist jetzt aktiv. Ganz rechts die beiden Speichern-Buttons.'); ?>

<?php echo $hb->note('Nicht vergessen', 'Klickst du im Bearbeitungsmodus auf einen Link zu einer anderen Seite, fragt nibbly nach, ob du den Bearbeitungsmodus verlassen möchtest. Beim Schließen des Tabs warnt der Browser. Abschnitte und Listeneinträge hinzufügen oder löschen speichert nibbly dagegen sofort.'); ?>

<div class="hb-prose">
  <p>Die Glocke oben rechts im Dashboard und im visuellen Editor zeigt die 50 neuesten Mitteilungen deines Benutzerkontos. Sie bleiben nach dem Abmelden erhalten und verfallen nach 24 Stunden. Mit dem Papierkorb löschst du eine einzelne Mitteilung. Mit „Alle Mitteilungen löschen“ in der Fußleiste leerst du deinen Verlauf. Ein Punkt an der Glocke kennzeichnet neue Warnungen oder Fehler. Das × an einer Einblendung schließt sie und lässt ihren Eintrag im Verlauf stehen.</p>
</div>

<h3>Wenn zwei gleichzeitig arbeiten</h3>
<div class="hb-prose">
  <p>Bearbeitet jemand anderes dieselbe Seite und speichert vor dir, überschreibt nibbly seine Arbeit nicht stillschweigend. Es erscheint das Fenster <?php echo $hb->ui('Inzwischen geändert'); ?> mit deiner ungespeicherten und der aktuell gespeicherten Fassung nebeneinander. Du kannst <?php echo $hb->ui('Weiter bearbeiten'); ?>, deine Änderungen als Datei sichern (<?php echo $hb->ui('Meine Änderungen herunterladen'); ?>) oder sie verwerfen und die neue Fassung laden. Am einfachsten: deinen Text aus dem linken Kasten kopieren, neu laden und wieder einfügen.</p>
</div>

<h3>Ältere Stände zurückholen</h3>
<div class="hb-prose">
  <p>Bei jedem Speichern sichert nibbly den vorherigen Stand der Seite oder des Beitrags; standardmäßig bleiben die letzten 30 Stände erhalten (abhängig von der gewählten Aufbewahrungsregel und geschützten Ständen). Damit kommst du auch nach dem Speichern noch zu einem früheren Stand zurück, siehe <?php echo $hb->ref('backups'); ?>.</p>
</div>

<h3>Den geöffneten Inhalt ansehen</h3>
<div class="hb-prose"><p>Im Dashboard gibt es oben genau einen Link zum Frontend: Im Editor heißt er <b>Seite ansehen</b>, <b>Beitrag ansehen</b> oder <b>Termin ansehen</b> und öffnet den gerade bearbeiteten Inhalt im selben Tab. Derselbe Link steht im Speicherbereich. In Übersichten und Einstellungen steht oben <b>Zur Website</b>; dieser Link führt zur Startseite. Für neue, noch nicht gespeicherte Inhalte oder globale Elemente ohne eigene Seitenadresse führt der Link ebenfalls zur Website.</p><p>Bei ungespeicherten Änderungen kannst du <b>Speichern und ansehen</b>, <b>Verwerfen und ansehen</b> oder <b>Abbrechen</b> wählen. Schlägt das Speichern fehl, bleibt der Editor geöffnet.</p><p>Mit <b>⌘-Klick am Mac</b>, <b>Strg-Klick unter Windows</b> oder der <b>mittleren Maustaste</b> öffnest du den zuletzt gespeicherten Stand in einem neuen Tab. Dabei gibt es keine Speicherabfrage; deine Änderungen bleiben im geöffneten Editor erhalten.</p></div>

<h3>Rückgängig im Inhaltseditor</h3>
<div class="hb-prose"><p>Oberhalb der Box „Seite speichern“ stehen die Seitenwerkzeuge und die Buttons für Rückgängig und Wiederholen. Buttons und ⌘Z/Strg+Z verwenden denselben Verlauf: Texte, Formularfelder sowie hinzugefügte, entfernte oder verschobene Blöcke. Zusammenhängende Texteingaben werden zu einem Schritt gebündelt. Wiederholen funktioniert mit ⇧⌘Z/Strg+Umschalt+Z, unter Windows auch mit Strg+Y. Neue Änderungen ersetzen den Wiederholen-Verlauf. Beim Laden einer anderen Seite beginnt ein neuer Verlauf.</p></div>
