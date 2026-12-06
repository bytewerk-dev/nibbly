<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Unter <?php echo $hb->nav('Seiten', 'pages'); ?> findest du links den Seitenbaum und rechts die Liste der ausgewählten Inhalte. Die Liste zeigt Titel, Adresse, SEO-Bewertung, Inhaltstyp und Änderungsdatum. Bei mehrsprachigen Websites wählst du die Sprache über der Liste; weitere Sprachfassungen haben eigene Spalten.</p>
</div>
<h3>Im Seitenbaum orientieren</h3>
<dl class="hb-fields">
  <div><dt>Ordner und Seiten</dt><dd>Ein Ordnersymbol kennzeichnet eine Seite mit Unterseiten, ein Seitensymbol einen einzelnen Eintrag. Unterseiten sind eingerückt. Ein Klick auf den Namen filtert die Liste rechts: bei einem Ordner auf dessen Inhalte, bei einer einzelnen Seite auf genau diesen Eintrag. Der Editor öffnet sich dabei noch nicht.</dd></div>
  <div><dt>Auf- und zuklappen</dt><dd>Der kleine Pfeil vor einem Ordner öffnet oder schließt seine Unterseiten. Der Name daneben wählt die Rubrik aus. Mit <?php echo $hb->ui('Alle aufklappen'); ?> und <?php echo $hb->ui('Alle zuklappen'); ?> steuerst du den ganzen Baum.</dd></div>
  <div><dt>Zur vollständigen Liste</dt><dd>Der Pfad direkt über der Tabelle zeigt deine aktuelle Auswahl. Ein Klick auf <?php echo $hb->ui('Alle Inhalte'); ?> im Pfad setzt die Auswahl und die Filter zurück. Eine übergeordnete Rubrik im Pfad führt zu deren Inhalt.</dd></div>
  <div><dt>Seite bearbeiten</dt><dd>Klick in der rechten Liste auf den Titel oder auf <?php echo $hb->ui('Bearbeiten'); ?>. Den Inhalt einer ausgewählten Ordnerseite öffnest du über <?php echo $hb->ui('Rubrikseite bearbeiten'); ?> oberhalb der Liste.</dd></div>
</dl>
<h3>Suchen und filtern</h3>
<div class="hb-prose">
  <p>Das Suchfeld findet Seiten nach ihrem Titel. Mit <?php echo $hb->ui('Inhalt'); ?> im Umschalter daneben sucht nibbly auch in Beschreibung, Texten, Abschnitten und Bildunterschriften.</p>
  <p>Sobald du eine Rubrik oder Seite ausgewählt hast, erscheint <?php echo $hb->ui('Suche auf aktuelle Auswahl beschränken'); ?> zwischen Suchfeld und Umschalter. Mit Häkchen bleibt die Suche innerhalb dieser Auswahl. Ohne Häkchen sucht sie über alle Rubriken der gewählten Sprache. Die Einstellung wirkt erst, wenn ein Suchbegriff eingegeben ist; der Inhaltstyp- und Statusfilter gelten weiterhin.</p>
  <p>Über <?php echo $hb->ui('Inhaltstyp'); ?> grenzt du die Liste zusätzlich ein, etwa auf Seiten oder Rubrikseiten. Je nach Website stehen weitere Typen zur Verfügung. Rubrik und Inhaltstyp sind unabhängig: Die Rubrik legt die Zuordnung fest, der Inhaltstyp beschreibt die Art des Inhalts.</p>
</div>
<?php echo $hb->shot('pages.webp', 'Seitenbaum mit ausgewählter Rubrik Wissen, ihren Unterseiten und der Suchbegrenzung neben dem Suchfeld', '<b>Seitenverwaltung.</b> Links die Auswahl, rechts ihre Inhalte. Markiert sind die Suchbegrenzung und der Pfad zurück zu „Alle Inhalte“.'); ?>
<dl class="hb-fields">
  <div><dt>Bearbeiten</dt><dd>Öffnet die Seite im Inhaltseditor des Dashboards (siehe unten).</dd></div>
  <div><dt>Ansehen</dt><dd>Öffnet die Seite auf der Website in einem neuen Tab. Dort bearbeitest du sie mit dem Visuellen Editor.</dd></div>
  <div><dt>Duplizieren</dt><dd>Legt eine Kopie an, praktisch als Vorlage für eine ähnliche Seite.</dd></div>
  <div><dt>Papierkorb</dt><dd>Verschiebt die Seite in den Papierkorb, ohne Rückfrage. Über den Filter <?php echo $hb->ui('Papierkorb'); ?> oben holst du sie mit <?php echo $hb->ui('Wiederherstellen'); ?> zurück.</dd></div>
  <div><dt>+ Erstellen</dt><dd>In der Spalte einer weiteren Sprache: legt die Übersetzung als Kopie an, die du dann übersetzt.</dd></div>
</dl>

<h3>Neue Seite anlegen</h3>
<ol class="hb-steps">
  <li><span>Klick oben rechts auf <?php echo $hb->btn('Neue Seite', 'primary', 'plus'); ?>.</span></li>
  <li><span>Gib einen <b>Titel</b> ein. Soll die Seite eine Unterseite werden, wähle die <b>übergeordnete Seite</b>. Wähle auch den passenden <b>Inhaltstyp</b>, falls mehrere angeboten werden. Den <b>Slug</b>, also den letzten Teil der Adresse, füllt nibbly aus dem Titel aus; die fertige Adresse steht darunter, etwa <code>/leistungen/beratung</code>.</span></li>
  <li><span><?php echo $hb->btn('Seite erstellen', 'primary'); ?>. Die neue Seite ist sofort öffentlich erreichbar. In welchem Menü sie erscheint, legst du im Inhaltseditor unter <b>Navigation</b> fest<?php if ($hb->module('menus') && $hb->isAdmin): ?> oder unter <?php echo $hb->ref('menus'); ?><?php endif; ?>.</span></li>
</ol>
<?php echo $hb->note('Entwürfe und private Seiten', 'Mit dem Häkchen <b>Entwurf</b> unter „Seite speichern“ bleibt eine Seite unsichtbar, solange sie noch entsteht; in der Liste filterst du nach ' . $hb->ui('Entwurf') . '. Für freigegebene Seiten mit eigenem Passwortschutz nutzt du direkt daneben <b>Privat</b>. Angemeldete Benutzer sehen Entwürfe und private Seiten ohne Passwort.'); ?>

<h3>Der Inhaltseditor</h3>
<div class="hb-prose">
  <p>Der Inhaltseditor zeigt eine Seite als Formular: oben Titel, darunter zum Aufklappen Navigation und Breadcrumb, dann die Abschnitte, die Beschreibung und ganz unten, durch eine Linie abgesetzt, die SEO-Felder. Rechts stehen oben <?php echo $hb->ui('Seitenwerkzeuge …'); ?> samt Rückgängig/Wiederholen, darunter das Feld <b>Seite speichern</b> mit <?php echo $hb->btn('Speichern', 'primary'); ?>, <?php echo $hb->ui('Ansehen'); ?>, den Sprachen sowie den Optionen <b>Entwurf</b> und <b>Privat</b>, gefolgt von Seitenbild, Seiteneinstellungen und Backups. Änderungen im Inhaltseditor gelten erst nach dem Speichern.</p>
</div>
<div class="hb-prose">
  <p>Die Abschnittsliste links klappst du über das Symbol neben ihrer Überschrift ein, dann haben die Felder die volle Breite. Seiten mit eigener Vorlage zeigen statt der Abschnitte ihre Feldgruppen; Felder, die auf der Website Formatierungen erlauben, bekommen dieselbe Textleiste wie ein Textabschnitt.</p>
</div>
<?php echo $hb->shot('page-editor.webp', 'Inhaltseditor einer Unterseite mit Textabschnitten und dem Bereich Rubrik und Inhaltstyp rechts', '<b>Inhaltseditor.</b> Links die Abschnitte, in der Mitte ihre Felder, rechts die Zuordnung und Seiteneinstellungen.'); ?>
<dl class="hb-fields">
  <div><dt>Abschnitte</dt><dd>Aufklappen zum Bearbeiten, am Griff ziehen zum Sortieren, mit <?php echo $hb->ui('Hier einfügen'); ?> einen neuen Abschnitt an einer Stelle einfügen. Hinweise wie „Alt-Text fehlt“ zeigen, wo etwas fehlt.</dd></div>
  <div><dt>Abschnittsliste</dt><dd>Links neben den Abschnitten, mit Suchfeld und Filter. Über das Symbol in ihrer Kopfzeile klappst du sie ein, dann nutzen die Felder die volle Breite; nibbly merkt sich das im Browser. <?php echo $hb->ui('Alle aufklappen'); ?> öffnet alle Abschnitte auf einmal.</dd></div>
  <div><dt>Seiten mit eigener Vorlage</dt><dd>Manche Seiten haben statt Abschnitten eigene Feldgruppen, etwa „hero“ oder „content“. Auch individuell gestaltete Module können als normale Abschnitte eingebunden sein. Alle erscheinen in derselben Ansicht; Felder, die auf der Website formatierten Text zeigen, haben eine Werkzeugleiste und den Umschalter <?php echo $hb->ui('Visuell'); ?> / <?php echo $hb->ui('Code'); ?>.</dd></div>
  <div><dt>Navigation, Breadcrumb</dt><dd>Zwei aufklappbare Zeilen direkt unter dem Titel: in welchen Menüs die Seite erscheint, und der Brotkrumenpfad.</dd></div>
  <div><dt>Rubrik &amp; Inhaltstyp</dt><dd>Rechts wählst du die übergeordnete Seite oder Rubrik in einer durchsuchbaren Baumauswahl. Der Inhaltstyp kann separat gewählt werden. Eine neue Zuordnung ändert die Seitenadresse nicht. Dafür gibt es „Verschieben / umbenennen …“ in den Seiteneinstellungen. Navigation und sichtbare Inhalte bearbeitest du weiterhin gesondert.</dd></div>
  <div><dt>Seitenbild</dt><dd>In der Seitenleiste: das Titelbild der Seite mit Alt-Text. Es erscheint auch auf den Übersichtskarten der übergeordneten Seite.</dd></div>
  <div><dt>Beschreibung</dt><dd>Unter den Abschnitten, vor SEO / AEO: der Kartentext auf der übergeordneten Seite und zugleich die Meta-Beschreibung. Das Feld kennt Fett, Kursiv und Links, aber keine Absätze; über <?php echo $hb->ui('Code'); ?> siehst du das HTML. In den Meta-Angaben landet der reine Text.</dd></div>
  <div><dt>Seiteneinstellungen</dt><dd>In der Seitenleiste: die Adresse. Mit <?php echo $hb->ui('Verschieben / umbenennen …'); ?> gibst du der Seite eine neue Adresse oder hängst sie unter eine andere Seite: Unterseiten ziehen mit, interne Links werden umgeschrieben, und die alte Adresse leitet dauerhaft auf die neue weiter.</dd></div>
  <div><dt>Entwurf und Privat</dt><dd>In der Seitenleiste direkt unter „Seite speichern“: <b>Entwurf</b> verbirgt unfertige Seiten vor Besuchern. <b>Privat</b> blendet die Felder für das eigene Seitenpasswort und den Hinweistext der Passwortseite ein.</dd></div>
  <div><dt>SEO / AEO</dt><dd>Am Ende der Seite, unter den Abschnitten: SEO-Titel, Meta Description (der Text unter dem Link in Google), eine Kurzantwort für KI-Suchen und das Bild für geteilte Links. Die SEO-Bewertung oben zeigt, was noch fehlt.</dd></div>
</dl>

<h3>Listen und Kacheln sortieren</h3>
<div class="hb-prose">
  <p>Wiederholte Einträge, etwa empfohlene Inhalte oder Kacheln, stehen im Inhaltseditor als nummerierte Liste. Zieh einen Eintrag am Griff links an die gewünschte Position. Mit den Pfeilen rechts verschiebst du ihn alternativ um einen Platz. Ein Klick auf den kleinen Pfeil oder den Eintragstitel klappt seine Felder auf.</p>
  <p>Die Inhalte bleiben beim Verschieben zusammen: Text, Bild und Verknüpfung wandern mit. Mit <?php echo $hb->ui('Eintrag hinzufügen'); ?> ergänzt du die Liste; der Papierkorb entfernt einen Eintrag. Die Änderung gilt erst nach <?php echo $hb->btn('Speichern', 'primary'); ?>. Im Visuellen Editor verschiebst du entsprechend eingerichtete Listen ebenfalls am Griff des jeweiligen Eintrags.</p>
</div>
<?php echo $hb->shot('sortable-list.webp', 'Nummerierte Liste empfohlener Inhalte mit Griff links und Pfeilen rechts', '<b>Reihenfolge ändern.</b> Am markierten Griff ziehen oder die Pfeile rechts verwenden.'); ?>
<div class="hb-prose"><p>Verweist eine Kachel auf eine andere Seite oder einen Beitrag, kannst du dessen Titel und Bild übernehmen. Die Auswahl ist unter <?php echo $hb->ref('links'); ?> erklärt.</p></div>

<h3>SEO-Bewertung</h3>
<div class="hb-prose">
  <p>Die Bewertung neben jedem Seitentitel und in der Leiste auf der Website lautet <?php echo $hb->ui('SEO gut'); ?>, <?php echo $hb->ui('SEO prüfen'); ?> oder <?php echo $hb->ui('SEO kritisch'); ?>, mit Punkten bis 100. Fährst du auf der Website darüber, siehst du die Liste der Hinweise, etwa eine fehlende Meta-Beschreibung oder Bilder ohne Alternativtext. Ein Klick in der Leiste auf der Website öffnet den Inhaltseditor; dort öffnet ein Klick auf die Bewertung die Seitenwerkzeuge unter „SEO“.</p>
</div>
