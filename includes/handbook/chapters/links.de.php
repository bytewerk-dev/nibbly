<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Buttons und eigenständige Links (etwa „Mehr erfahren“ oder Links im Footer) klickst du im Bearbeitungsmodus einfach an. Es öffnet sich das Fenster <?php echo $hb->ui('Link bearbeiten'); ?>. Links mitten im Fließtext setzt du über die Werkzeugleiste, siehe <?php echo $hb->ref('texts'); ?>.</p>
</div>
<?php echo $hb->shot('link-editor.webp', 'Fenster Link bearbeiten mit Text, Linkziel, Adresse und den Optionen In neuem Tab öffnen und Als Download anbieten', '<b>Link bearbeiten.</b> Oben der sichtbare Text, darunter das Ziel.'); ?>
<dl class="hb-fields">
  <div><dt>Text</dt><dd>Was auf dem Button oder Link steht.</dd></div>
  <div><dt>Linkziel</dt><dd>Das Auswahlfeld listet unter <b>Seiten</b> alle Seiten der Website. <b>Benutzerdefiniert</b> nimmt eine beliebige Adresse, etwa zu einer anderen Website (mit <code>https://</code>), eine E-Mail-Adresse (<code>mailto:</code>) oder eine Telefonnummer (<code>tel:</code>).</dd></div>
  <div><dt>In neuem Tab öffnen</dt><dd>Sinnvoll für Links auf fremde Websites, damit deine Seite offen bleibt.</dd></div>
  <div><dt>Als Download anbieten</dt><dd>Für Dateien wie PDFs, Office-Dokumente oder ZIP-Archive: Der Browser lädt die Datei herunter, statt sie anzuzeigen. Bei anderen Zielen ist die Option ausgegraut.</dd></div>
</dl>
<div class="hb-prose">
  <p>Mit <?php echo $hb->btn('Speichern', 'primary'); ?> im Fenster übernimmst du den Link in die Seite. Online ist er, wie alle anderen Änderungen, erst nach dem Speichern oben in der Leiste.</p>
</div>
<?php echo $hb->note('Link testen', 'Im Bearbeitungsmodus öffnet ein Klick auf einen Link das Fenster statt der Zielseite. Zum Ausprobieren beendest du den Bearbeitungsmodus und klickst den Link dann an.'); ?>

<h3>Kacheln mit bestehenden Inhalten verknüpfen</h3>
<div class="hb-prose">
  <p>Ein <b>Inhaltsverweis</b> verknüpft eine Kachel mit einer vorhandenen Seite oder einem Beitrag. Titel und Bild werden vom Ziel übernommen. Du kannst einen solchen Block über das Plus zwischen den Abschnitten hinzufügen. Manche Websites verwenden dieselbe Auswahl auch in ihren Kachellisten.</p>
</div>
<ol class="hb-steps">
  <li><span>Öffne im Visuellen Editor die Kachel über <b>Bearbeiten</b> in ihrer Werkzeugleiste. Im Inhaltseditor klappst du den entsprechenden Abschnitt oder Listeneintrag auf.</span></li>
  <li><span>Wähle die <b>Inhaltsart</b>: Seiten oder Beiträge. Bei Seiten wählst du den <b>Seitenbereich</b> im aufklappbaren Baum und bei Bedarf den <b>Seitentyp</b>. Unterbereiche werden mit einbezogen; <b>Nur direkte Unterseiten</b> beschränkt die Auswahl auf die unmittelbar zugeordneten Seiten. Bei Beiträgen wählst du stattdessen die <b>Beitragsrubrik</b>. Mehrere markierte Bereiche oder Rubriken werden gemeinsam berücksichtigt.</span></li>
  <li><span>Wähle unter <b>Seite oder Beitrag</b> das gewünschte Ziel. Die Auswahl enthält nur passende, verfügbare Inhalte.</span></li>
  <li><span>Lass <b>Titel</b> leer, um den Titel des Ziels zu übernehmen. Ein eigener Eintrag gilt nur für diese Kachel. Das Kachelbild wird ebenfalls übernommen; über <b>Anderes Bild auswählen</b> kannst du ein eigenes verwenden und dessen Bildbeschreibung eintragen.</span></li>
  <li><span>Über <b>Originaltitel verwenden</b> beziehungsweise <b>Originalbild verwenden</b> entfernst du eine Überschreibung. Spätere Änderungen am Ziel werden dann wieder automatisch übernommen. Im Visuellen Editor übernimmst du zuerst den Dialog und speicherst anschließend oben in der Leiste; im Inhaltseditor speicherst du die Seite.</span></li>
</ol>
<?php echo $hb->shot('content-reference.webp', 'Inhaltsauswahl mit Seitenbereichsbaum, Zielseite, eigenem Kacheltitel und übernommenem Bild', '<b>Inhaltsverweis.</b> Hier hat die Kachel einen eigenen Titel; das Bild kommt weiterhin von der verknüpften Seite.'); ?>
<?php echo $hb->note('Auswahl bleibt erhalten', 'Wenn du die Filter änderst, wird ein bereits gewähltes Ziel nicht automatisch ersetzt. Liegt es außerhalb der Filter, erscheint ein Hinweis. Ist das Ziel nicht mehr verfügbar, wähle ein anderes; Besuchern wird dann keine leere Verweiskachel angezeigt.'); ?>
