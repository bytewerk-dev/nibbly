<?php
/**
 * Visitor-facing strings of the core templates, in the language of the page.
 *
 * t() (admin/lang/i18n.php) follows the admin language; these strings follow the
 * page being viewed instead, like the event labels in formatEventDate(). English,
 * German, Spanish and Polish match the starter content; other languages fall back to English.
 */

/** Page language: the given code, else $currentLang of the request, else the primary language. */
function nibblyPublicLang(?string $lang = null): string {
    $lang = $lang ?? ($GLOBALS['currentLang'] ?? null) ?? (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en');
    return strtolower((string)$lang);
}

/** A visitor-facing string in the page language (English fallback, then the key). */
function nibblyPublicString(string $key, ?string $lang = null): string {
    static $strings = [
        'nav_home' => ['en' => 'Home', 'de' => 'Startseite', 'es' => 'Inicio', 'pl' => 'Strona główna'],
        'nav_primary' => ['en' => 'Primary navigation', 'de' => 'Hauptnavigation', 'es' => 'Navegación principal', 'pl' => 'Nawigacja główna'],
        'nav_mobile' => ['en' => 'Mobile navigation', 'de' => 'Mobile Navigation', 'es' => 'Navegación móvil', 'pl' => 'Nawigacja mobilna'],
        'nav_language' => ['en' => 'Language selection', 'de' => 'Sprachauswahl', 'es' => 'Selección de idioma', 'pl' => 'Wybór języka'],
        'nav_footer' => ['en' => 'Footer', 'de' => 'Fußzeile', 'es' => 'Pie de página', 'pl' => 'Stopka'],
        'nav_open' => ['en' => 'Open menu', 'de' => 'Menü öffnen', 'es' => 'Abrir menú', 'pl' => 'Otwórz menu'],
        'nav_close' => ['en' => 'Close menu', 'de' => 'Menü schließen', 'es' => 'Cerrar menú', 'pl' => 'Zamknij menu'],
        'theme_toggle' => ['en' => 'Toggle theme', 'de' => 'Farbschema wechseln', 'es' => 'Cambiar tema', 'pl' => 'Zmień motyw'],
        'theme_light' => ['en' => 'Light theme', 'de' => 'Helles Farbschema', 'es' => 'Tema claro', 'pl' => 'Jasny motyw'],
        'theme_dark' => ['en' => 'Dark theme', 'de' => 'Dunkles Farbschema', 'es' => 'Tema oscuro', 'pl' => 'Ciemny motyw'],
        'skip_to_content' => [
            'en' => 'Skip to main content',
            'de' => 'Zum Inhalt springen',
            'es' => 'Saltar al contenido principal',
            'pl' => 'Przejdź do głównej treści',
        ],
        'form_requires_js' => [
            'en' => 'This form requires JavaScript.',
            'de' => 'Dieses Formular benötigt JavaScript.',
            'es' => 'Este formulario requiere JavaScript.',
            'pl' => 'Ten formularz wymaga włączonej obsługi JavaScript.',
        ],
        // Form messages (includes/forms.php, api/form-submit.php); {field} = field label
        'form_send' => [
            'en' => 'Send',
            'de' => 'Absenden',
            'es' => 'Enviar',
            'pl' => 'Wyślij',
        ],
        'form_sending' => [
            'en' => 'Sending…',
            'de' => 'Wird gesendet…',
            'es' => 'Enviando…',
            'pl' => 'Wysyłanie…',
        ],
        'form_send_error' => [
            'en' => 'Could not send the form. Please try again later.',
            'de' => 'Fehler beim Senden. Bitte versuch es später noch einmal.',
            'es' => 'No se pudo enviar el formulario. Inténtalo de nuevo más tarde.',
            'pl' => 'Nie udało się wysłać formularza. Spróbuj ponownie później.',
        ],
        'form_field_required' => [
            'en' => '{field} is required',
            'de' => '{field} ist erforderlich',
            'es' => '{field} es obligatorio',
            'pl' => 'Pole {field} jest wymagane',
        ],
        'form_email_invalid' => [
            'en' => 'Valid email is required',
            'de' => 'Gültige E-Mail ist erforderlich',
            'es' => 'Se requiere un correo electrónico válido',
            'pl' => 'Wymagany jest prawidłowy adres e-mail',
        ],
        'form_not_found' => [
            'en' => 'Form not found.',
            'de' => 'Formular nicht gefunden.',
            'es' => 'Formulario no encontrado.',
            'pl' => 'Nie znaleziono formularza.',
        ],
        'form_too_many' => [
            'en' => 'Too many attempts. Please try again later.',
            'de' => 'Zu viele Versuche. Bitte versuch es später noch einmal.',
            'es' => 'Demasiados intentos. Inténtalo de nuevo más tarde.',
            'pl' => 'Zbyt wiele prób. Spróbuj ponownie później.',
        ],
        'form_expired' => [
            'en' => 'The form expired or was submitted too quickly. Please try again.',
            'de' => 'Das Formular ist abgelaufen oder wurde zu schnell gesendet. Bitte versuch es noch einmal.',
            'es' => 'El formulario ha caducado o se envió demasiado rápido. Inténtalo de nuevo.',
            'pl' => 'Formularz wygasł lub został wysłany zbyt szybko. Spróbuj ponownie.',
        ],
        // Comments and guestbook (includes/comments.php); {question} = the arithmetic question
        'comments_title' => ['en' => 'Comments', 'de' => 'Kommentare', 'es' => 'Comentarios', 'pl' => 'Komentarze'],
        'comments_guestbook_title' => ['en' => 'Entries', 'de' => 'Einträge', 'es' => 'Entradas', 'pl' => 'Wpisy'],
        'comments_form_title' => ['en' => 'Write a comment', 'de' => 'Kommentar schreiben', 'es' => 'Escribir un comentario', 'pl' => 'Napisz komentarz'],
        'comments_guestbook_form_title' => ['en' => 'Write an entry', 'de' => 'Eintrag schreiben', 'es' => 'Escribir una entrada', 'pl' => 'Dodaj wpis'],
        'comments_empty' => ['en' => 'No comments yet.', 'de' => 'Noch keine Kommentare.', 'es' => 'Aún no hay comentarios.', 'pl' => 'Nie ma jeszcze żadnych komentarzy.'],
        'comments_closed' => ['en' => 'Comments are closed.', 'de' => 'Kommentare sind geschlossen.', 'es' => 'Los comentarios están cerrados.', 'pl' => 'Dodawanie komentarzy jest wyłączone.'],
        'comments_reply' => ['en' => 'Reply', 'de' => 'Antworten', 'es' => 'Responder', 'pl' => 'Odpowiedz'],
        'comments_replying_to' => ['en' => 'Reply to', 'de' => 'Antwort an', 'es' => 'Respuesta a', 'pl' => 'Odpowiedź do'],
        'comments_cancel_reply' => ['en' => 'Cancel reply', 'de' => 'Antwort abbrechen', 'es' => 'Cancelar respuesta', 'pl' => 'Anuluj odpowiedź'],
        'comments_owner' => ['en' => 'Author', 'de' => 'Autor', 'es' => 'Autor', 'pl' => 'Autor'],
        'comments_anonymous' => ['en' => 'Anonymous', 'de' => 'Anonym', 'es' => 'Anónimo', 'pl' => 'Anonim'],
        'comments_name' => ['en' => 'Name', 'de' => 'Name', 'es' => 'Nombre', 'pl' => 'Imię'],
        'comments_email' => ['en' => 'E-mail', 'de' => 'E-Mail', 'es' => 'Correo electrónico', 'pl' => 'Adres e-mail'],
        'comments_email_hint' => ['en' => 'Is never published.', 'de' => 'Wird nicht veröffentlicht.', 'es' => 'No se publica.', 'pl' => 'Nie będzie publikowany.'],
        'comments_comment' => ['en' => 'Comment', 'de' => 'Kommentar', 'es' => 'Comentario', 'pl' => 'Komentarz'],
        'comments_entry' => ['en' => 'Entry', 'de' => 'Eintrag', 'es' => 'Entrada', 'pl' => 'Wpis'],
        'comments_question' => ['en' => 'Spam check: what is {question}?', 'de' => 'Spamschutz: Was ergibt {question}?', 'es' => 'Control de spam: ¿cuánto es {question}?', 'pl' => 'Ochrona przed spamem: ile wynosi {question}?'],
        'comments_privacy' => ['en' => 'Name and text are published, the e-mail address is stored only for this entry.', 'de' => 'Name und Text werden veröffentlicht, die E-Mail-Adresse wird nur zu diesem Eintrag gespeichert.', 'es' => 'El nombre y el texto se publican; el correo solo se guarda para esta entrada.', 'pl' => 'Imię i treść zostaną opublikowane, a adres e-mail będzie przechowywany wyłącznie na potrzeby tego wpisu.'],
        'comments_privacy_moderated' => ['en' => 'Entries appear after approval. Name and text are published, the e-mail address is stored only for this entry and never shown.', 'de' => 'Einträge erscheinen nach Freigabe. Name und Text werden veröffentlicht, die E-Mail-Adresse wird nur zu diesem Eintrag gespeichert und nie angezeigt.', 'es' => 'Las entradas aparecen tras su aprobación. El nombre y el texto se publican; el correo solo se guarda para esta entrada.', 'pl' => 'Wpisy pojawią się po zatwierdzeniu. Imię i treść zostaną opublikowane, a adres e-mail będzie przechowywany wyłącznie na potrzeby tego wpisu i nigdy nie będzie wyświetlany.'],
        'comments_send' => ['en' => 'Submit', 'de' => 'Absenden', 'es' => 'Enviar', 'pl' => 'Wyślij'],
        'comments_thanks_pending' => ['en' => 'Thank you! Your entry will appear after approval.', 'de' => 'Danke! Dein Eintrag erscheint nach der Freigabe.', 'es' => '¡Gracias! Tu entrada aparecerá tras su aprobación.', 'pl' => 'Dziękujemy! Twój wpis pojawi się po zatwierdzeniu.'],
        'comments_thanks_published' => ['en' => 'Thank you! Your entry has been published.', 'de' => 'Danke! Dein Eintrag wurde veröffentlicht.', 'es' => '¡Gracias! Tu entrada se ha publicado.', 'pl' => 'Dziękujemy! Twój wpis został opublikowany.'],
        'comments_too_fast' => ['en' => 'That was quick. Please wait a moment and try again.', 'de' => 'Das ging zu schnell. Bitte einen Moment warten und noch einmal absenden.', 'es' => 'Demasiado rápido. Espera un momento e inténtalo de nuevo.', 'pl' => 'To było zbyt szybko. Poczekaj chwilę i spróbuj ponownie.'],
        'comments_wrong_answer' => ['en' => 'The answer to the spam check is not right.', 'de' => 'Die Antwort auf die Rechenfrage stimmt nicht.', 'es' => 'La respuesta al control de spam no es correcta.', 'pl' => 'Odpowiedź na pytanie zabezpieczające przed spamem jest nieprawidłowa.'],
        'comments_too_long' => ['en' => 'The text is too long.', 'de' => 'Der Text ist zu lang.', 'es' => 'El texto es demasiado largo.', 'pl' => 'Tekst jest zbyt długi.'],
        'comments_duplicate' => ['en' => 'This entry already exists.', 'de' => 'Diesen Eintrag gibt es schon.', 'es' => 'Esta entrada ya existe.', 'pl' => 'Taki wpis już istnieje.'],
        'form_check_input' => [
            'en' => 'The message could not be sent. Please check your input.',
            'de' => 'Die Nachricht konnte nicht gesendet werden. Bitte prüf deine Eingaben.',
            'es' => 'No se pudo enviar el mensaje. Revisa tus datos.',
            'pl' => 'Nie udało się wysłać wiadomości. Sprawdź wprowadzone dane.',
        ],
        'form_save_failed' => [
            'en' => 'The message could not be saved. Please try again later.',
            'de' => 'Die Nachricht konnte nicht gespeichert werden. Bitte versuch es später noch einmal.',
            'es' => 'No se pudo guardar el mensaje. Inténtalo de nuevo más tarde.',
            'pl' => 'Nie udało się zapisać wiadomości. Spróbuj ponownie później.',
        ],
        'form_send_failed' => [
            'en' => 'The message could not be sent. Please try again later.',
            'de' => 'Die Nachricht konnte nicht gesendet werden. Bitte versuch es später noch einmal.',
            'es' => 'No se pudo enviar el mensaje. Inténtalo de nuevo más tarde.',
            'pl' => 'Nie udało się wysłać wiadomości. Spróbuj ponownie później.',
        ],
        'form_load_error' => [
            'en' => 'This form could not be loaded. Please try again later.',
            'de' => 'Das Formular konnte nicht geladen werden. Bitte versuch es später noch einmal.',
            'es' => 'No se pudo cargar el formulario. Inténtalo de nuevo más tarde.',
            'pl' => 'Nie udało się załadować formularza. Spróbuj ponownie później.',
        ],
        // Event and person pages (includes/event-page.php, includes/person-page.php)
        'events_back' => [
            'en' => 'All events',
            'de' => 'Alle Termine',
            'es' => 'Todos los eventos',
            'pl' => 'Wszystkie wydarzenia',
        ],
        'people_back' => [
            'en' => 'Back',
            'de' => 'Zurück',
            'es' => 'Volver',
            'pl' => 'Wstecz',
        ],
        'not_found' => [
            'en' => 'Not found',
            'de' => 'Nicht gefunden',
            'es' => 'No encontrado',
            'pl' => 'Nie znaleziono',
        ],
        'event_admission' => [
            'en' => 'Admission',
            'de' => 'Eintritt',
            'es' => 'Entrada',
            'pl' => 'Wstęp',
        ],
        'event_website' => [
            'en' => 'Visit website',
            'de' => 'Zur Website',
            'es' => 'Visitar web',
            'pl' => 'Odwiedź stronę internetową',
        ],
        'more_details' => [
            'en' => 'Details',
            'de' => 'Details',
            'es' => 'Detalles',
            'pl' => 'Szczegóły',
        ],
        'timeline_upcoming' => [
            'en' => 'upcoming',
            'de' => 'geplant',
            'es' => 'próximamente',
            'pl' => 'nadchodzące',
        ],
        // News lists, archive pages and pagination (includes/news-helper.php, includes/news-archive.php)
        'news_back' => [
            'en' => '&larr; Back to News',
            'de' => '&larr; Zurück zu Neuigkeiten',
            'es' => '&larr; Volver a noticias',
            'fr' => '&larr; Retour aux actualités',
            'it' => '&larr; Torna alle news',
            'pt' => '&larr; Voltar às notícias',
            'tr' => '&larr; Haberlere dön',
            'cs' => '&larr; Zpět na novinky',
            'pl' => '&larr; Wróć do aktualności',
        ],
        'news_archive_all' => [
            'en' => 'All posts',
            'de' => 'Alle Beiträge',
            'es' => 'Todas las publicaciones',
            'pl' => 'Wszystkie wpisy',
        ],
        'news_archive_tag' => [
            'en' => 'Topic: {tag}',
            'de' => 'Thema: {tag}',
            'es' => 'Tema: {tag}',
            'pl' => 'Temat: {tag}',
        ],
        'news_archive_year' => [
            'en' => 'Posts from {year}',
            'de' => 'Beiträge aus {year}',
            'es' => 'Publicaciones de {year}',
            'pl' => 'Wpisy z roku {year}',
        ],
        'news_archive_decade' => [
            'en' => 'Posts from the {decade}s',
            'de' => 'Beiträge aus den {decade}er-Jahren',
            'es' => 'Publicaciones de los años {decade}',
            'pl' => 'Wpisy z dekady od {decade} roku',
        ],
        'news_categories' => [
            'en' => 'Categories',
            'de' => 'Rubriken',
            'es' => 'Categorías',
            'pl' => 'Kategorie',
        ],
        'news_tags' => [
            'en' => 'Topics',
            'de' => 'Themen',
            'es' => 'Temas',
            'pl' => 'Tematy',
        ],
        'news_image_hidden' => [
            'en' => 'Title image: not in the post, previews only',
            'de' => 'Titelbild: nicht im Beitrag, nur in Vorschauen',
            'es' => 'Imagen de portada: solo en las vistas previas',
            'pl' => 'Obraz tytułowy: niewidoczny we wpisie, wyświetlany tylko w podglądach',
        ],
        'news_photo_credit' => [
            'en' => 'Photo:',
            'de' => 'Foto:',
            'es' => 'Foto:',
            'pl' => 'Zdjęcie:',
        ],
        'news_photo_credits' => [
            'en' => 'Photos:',
            'de' => 'Fotos:',
            'es' => 'Fotos:',
            'pl' => 'Zdjęcia:',
        ],
        'news_photo_credit_placeholder' => [
            'en' => 'Photo credit for all images …',
            'de' => 'Fotonachweis für alle Bilder …',
            'es' => 'Créditos de todas las fotos …',
            'pl' => 'Informacja o autorstwie wszystkich zdjęć …',
        ],
        'pagination_label' => [
            'en' => 'Pagination',
            'de' => 'Seitennavigation',
            'es' => 'Paginación',
            'pl' => 'Nawigacja po stronach',
        ],
        'pagination_prev' => [
            'en' => 'Previous',
            'de' => 'Zurück',
            'es' => 'Anterior',
            'pl' => 'Poprzednia',
        ],
        'pagination_next' => [
            'en' => 'Next',
            'de' => 'Weiter',
            'es' => 'Siguiente',
            'pl' => 'Następna',
        ],
        'pagination_page' => [
            'en' => 'Page {page}',
            'de' => 'Seite {page}',
            'es' => 'Página {page}',
            'pl' => 'Strona {page}',
        ],
        'pagination_summary' => [
            'en' => 'Page {page} of {pages}',
            'de' => 'Seite {page} von {pages}',
            'es' => 'Página {page} de {pages}',
            'pl' => 'Strona {page} z {pages}',
        ],
        // Search (includes/search-helper.php, includes/search.php)
        'search_label' => [
            'en' => 'Search',
            'de' => 'Suche',
            'es' => 'Buscar',
            'pl' => 'Wyszukaj',
        ],
        'search_placeholder' => [
            'en' => 'Search the site…',
            'de' => 'Website durchsuchen…',
            'es' => 'Buscar en el sitio…',
            'pl' => 'Szukaj na stronie…',
        ],
        'search_button' => [
            'en' => 'Search',
            'de' => 'Suchen',
            'es' => 'Buscar',
            'pl' => 'Szukaj',
        ],
        'search_title' => [
            'en' => 'Search',
            'de' => 'Suche',
            'es' => 'Búsqueda',
            'pl' => 'Wyszukiwanie',
        ],
        'search_results_for' => [
            'en' => 'Results for “{query}”',
            'de' => 'Ergebnisse für „{query}“',
            'es' => 'Resultados para «{query}»',
            'pl' => 'Wyniki wyszukiwania dla „{query}”',
        ],
        'search_count' => [
            'en' => '{count} results',
            'de' => '{count} Treffer',
            'es' => '{count} resultados',
            'pl' => 'Liczba wyników: {count}',
        ],
        'search_count_one' => [
            'en' => '1 result',
            'de' => '1 Treffer',
            'es' => '1 resultado',
            'pl' => '1 wynik',
        ],
        'search_none' => [
            'en' => 'Nothing found. Try another word or a shorter one.',
            'de' => 'Nichts gefunden. Versuch es mit einem anderen oder kürzeren Begriff.',
            'es' => 'No se encontró nada. Prueba con otra palabra o una más corta.',
            'pl' => 'Nic nie znaleziono. Spróbuj użyć innego lub krótszego słowa.',
        ],
        'search_too_short' => [
            'en' => 'Please enter at least {min} characters.',
            'de' => 'Bitte gib mindestens {min} Zeichen ein.',
            'es' => 'Introduce al menos {min} caracteres.',
            'pl' => 'Minimalna liczba znaków: {min}.',
        ],
        'search_intro' => [
            'en' => 'Search posts and pages.',
            'de' => 'Beiträge und Seiten durchsuchen.',
            'es' => 'Buscar en publicaciones y páginas.',
            'pl' => 'Przeszukaj wpisy i strony.',
        ],
        'search_type_page' => [
            'en' => 'Page',
            'de' => 'Seite',
            'es' => 'Página',
            'pl' => 'Strona',
        ],
        'search_type_post' => [
            'en' => 'Post',
            'de' => 'Beitrag',
            'es' => 'Publicación',
            'pl' => 'Wpis',
        ],
        // Timeline of posts (renderNewsTimeline())
        'timeline_jump_label' => [
            'en' => 'Jump to',
            'de' => 'Springe zu',
            'es' => 'Ir a',
            'pl' => 'Przejdź do',
        ],
        'timeline_read_more' => [
            'en' => 'Read the post',
            'de' => 'Zum Beitrag',
            'es' => 'Leer la publicación',
            'pl' => 'Przeczytaj wpis',
        ],
        'timeline_empty' => [
            'en' => 'No entries yet.',
            'de' => 'Noch keine Einträge.',
            'es' => 'Todavía no hay entradas.',
            'pl' => 'Nie ma jeszcze żadnych wpisów.',
        ],
        'feed_title' => [
            'en' => 'Posts (RSS)',
            'de' => 'Beiträge (RSS)',
            'es' => 'Publicaciones (RSS)',
            'pl' => 'Wpisy (RSS)',
        ],
        // Lock pages (includes/access-guard.php): maintenance mode and password-protected pages
        'lock_label_maintenance' => ['en' => 'Maintenance', 'de' => 'Wartung', 'es' => 'Mantenimiento', 'pl' => 'Przerwa techniczna'],
        'lock_label_private' => ['en' => 'Private', 'de' => 'Privat', 'es' => 'Privado', 'pl' => 'Prywatna'],
        'lock_label_launch' => ['en' => 'Launch', 'de' => 'Launch', 'es' => 'Lanzamiento', 'pl' => 'Uruchomienie'],
        'lock_maintenance_title' => ['en' => 'Maintenance', 'de' => 'Wartungsarbeiten', 'es' => 'Mantenimiento', 'pl' => 'Przerwa techniczna'],
        'lock_maintenance_text' => ['en' => 'We will be back online shortly.', 'de' => 'Wir sind in Kürze wieder online.', 'es' => 'Volveremos a estar en línea en breve.', 'pl' => 'Wkrótce ponownie będziemy dostępni.'],
        'lock_private_title' => ['en' => 'Protected page', 'de' => 'Geschützte Seite', 'es' => 'Página protegida', 'pl' => 'Strona chroniona'],
        'lock_private_text' => ['en' => 'Enter the password to open this page.', 'de' => 'Bitte gib das Passwort ein, um diese Seite zu öffnen.', 'es' => 'Introduce la contraseña para abrir esta página.', 'pl' => 'Wprowadź hasło, aby otworzyć tę stronę.'],
        'lock_password' => ['en' => 'Password', 'de' => 'Passwort', 'es' => 'Contraseña', 'pl' => 'Hasło'],
        'lock_unlock' => ['en' => 'Unlock', 'de' => 'Freischalten', 'es' => 'Desbloquear', 'pl' => 'Odblokuj'],
        'lock_wrong_password' => ['en' => 'The password is not correct.', 'de' => 'Das Passwort ist nicht korrekt.', 'es' => 'La contraseña no es correcta.', 'pl' => 'Nieprawidłowe hasło.'],
        'lock_days' => ['en' => 'days', 'de' => 'Tage', 'es' => 'días', 'pl' => 'dni'],
        'lock_hours' => ['en' => 'hrs', 'de' => 'Std', 'es' => 'h', 'pl' => 'godz.'],
        'lock_minutes' => ['en' => 'min', 'de' => 'Min', 'es' => 'min', 'pl' => 'min.'],
        'lock_seconds' => ['en' => 'sec', 'de' => 'Sek', 'es' => 's', 'pl' => 's'],
    ];
    $lang = nibblyPublicLang($lang);
    return $strings[$key][$lang] ?? $strings[$key]['en'] ?? $key;
}

function nibblyPolishDate(DateTimeInterface $date): string {
    $months = ['', 'stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca',
               'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'];
    return $date->format('j') . ' ' . $months[(int)$date->format('n')] . ' ' . $date->format('Y');
}

/**
 * A news date in the page language: "Oct 23, 2026" / "23. Oktober 2026" / "23 de octubre de 2026" / "23 października 2026".
 * $long spells the English month out ("October 23, 2026"), as on the post page.
 */
function nibblyFormatNewsDate(DateTimeInterface $date, ?string $lang = null, bool $long = false): string {
    $lang = nibblyPublicLang($lang);
    if ($lang === 'pl') return nibblyPolishDate($date);
    if (($lang === 'de' || $lang === 'es') && function_exists('formatEventDateShort')) {
        return formatEventDateShort($date->format('Y-m-d'), $lang);
    }
    return $date->format($long ? 'F j, Y' : 'M j, Y');
}
