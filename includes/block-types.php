<?php
/**
 * Block Type Registry
 *
 * Central definition of all available block types.
 * Each type defines: label, category, icon, default values, and editor fields.
 * Renderers live in includes/block-renderers/{type}.php
 */

require_once __DIR__ . '/../admin/lang/i18n.php';

require_once __DIR__ . '/people.php';

$imageWidthOptions = [];
foreach ([
    'full' => ['option.full_width', 100],
    'half' => ['option.half_width', 50],
    'medium' => ['option.medium', 33],
    'small' => ['option.small', 25],
] as $width => [$label, $percent]) {
    $imageWidthOptions[] = [
        'value' => $width,
        'label' => t('option.image_width_percent', ['label' => t($label), 'percent' => (string)$percent]),
    ];
}

$nibblyBlockTypes = [
    'content-reference' => [
        'label'=>t('block.content_reference'), 'category'=>'cards', 'icon'=>'card',
        'defaults'=>['reference'=>['type'=>'content-reference','target'=>'','kind'=>'','categories'=>[]]],
        'fields'=>[['key'=>'reference','type'=>'content-reference','label'=>t('field.reference')]],
    ],
    'person' => [
        'label' => t('people.person'), 'category' => 'cards', 'icon' => 'person',
        'defaults' => ['personId' => ''],
        'fields' => [['key' => 'personId', 'type' => 'select', 'label' => t('people.person'), 'options' => nibblyPeopleBlockOptions(), 'hint' => t('people.choose_hint')]],
    ],
    'team' => [
        'label' => t('people.team'), 'category' => 'cards', 'icon' => 'person',
        'defaults' => ['group' => '', 'columns' => '3', 'details' => 'summary'],
        'fields' => [
            ['key' => 'group', 'type' => 'input', 'label' => t('people.group_filter'), 'hint' => t('people.group_hint')],
            ['key' => 'columns', 'type' => 'select', 'label' => t('people.columns'), 'options' => [['value'=>'2','label'=>'2'],['value'=>'3','label'=>'3'],['value'=>'4','label'=>'4']]],
            ['key' => 'details', 'type' => 'select', 'label' => t('people.details'), 'options' => [['value'=>'summary','label'=>t('people.summary')],['value'=>'full','label'=>t('people.biography')]]],
        ],
    ],
    'text' => [
        'label'    => t('block.text'),
        'category' => 'content',
        'icon'     => 'text',
        'defaults' => ['title' => 'New text block', 'content' => '<p>Lorem ipsum dolor sit amet.</p>', 'titleTag' => 'h2'],
        'fields'   => [
            ['key' => 'title',    'type' => 'input',    'label' => t('field.title'), 'required' => false],
            ['key' => 'titleTag', 'type' => 'select',   'label' => t('field.heading_level'), 'options' => [
                ['value' => 'h1', 'label' => 'H1'],
                ['value' => 'h2', 'label' => 'H2'],
                ['value' => 'h3', 'label' => 'H3'],
                ['value' => 'h4', 'label' => 'H4'],
                ['value' => 'h5', 'label' => 'H5'],
                ['value' => 'h6', 'label' => 'H6'],
            ]],
            ['key' => 'content',  'type' => 'wysiwyg',  'label' => t('field.content')],
            // styles from includes/text-styles.php plus the site's content/text-styles.json
            ['key' => 'style',    'type' => 'select',   'label' => t('field.style'), 'options' => textStyleOptions()],
            // optional image rendered by the text renderer: floated right/left in the text, or at the
            // bottom right as tall as the text (for boxed styles); sites style .block-text__image
            ['key' => 'image',         'type' => 'image',  'label' => t('field.image_optional'), 'required' => false],
            ['key' => 'imageAlt',      'type' => 'input',  'label' => t('field.alt_text')],
            ['key' => 'imagePosition', 'type' => 'select', 'label' => t('field.image_position'), 'options' => [
                ['value' => 'right', 'label' => t('option.image_right')],
                ['value' => 'left',  'label' => t('option.image_left')],
                ['value' => 'end',   'label' => t('option.image_end')],
            ]],
            ['key' => 'imageSize',     'type' => 'select', 'label' => t('field.image_size'), 'options' => [
                ['value' => 'medium', 'label' => t('option.image_size_medium')],
                ['value' => 'small',  'label' => t('option.image_size_small')],
                ['value' => 'hang',   'label' => t('option.image_size_hang')],
            ]],
            ['key' => 'imageStyle',    'type' => 'select', 'label' => t('field.image_style'), 'options' => [
                ['value' => 'shadow', 'label' => t('option.image_style_shadow')],
                ['value' => 'plain',  'label' => t('option.image_style_plain')],
            ]],
        ],
    ],

    'gallery' => [
        'label'    => t('block.gallery'),
        'category' => 'media',
        'icon'     => 'gallery',
        // images: [{src, alt, caption, credit}], edited with its own UI in the dashboard and inline
        'defaults' => ['images' => [], 'layout' => 'column'],
        'fields'   => [],
    ],

    'youtube' => [
        'label'    => t('block.youtube'),
        'category' => 'media',
        'icon'     => 'video',
        'defaults' => ['title' => 'Video', 'videoId' => ''],
        'fields'   => [
            ['key' => 'title',   'type' => 'input', 'label' => t('field.title'), 'required' => false],
            ['key' => 'videoId', 'type' => 'input', 'label' => t('field.video_id'), 'hint' => t('field.video_id_hint'), 'preview' => 'youtube'],
        ],
    ],

    'soundcloud' => [
        'label'    => t('block.soundcloud'),
        'category' => 'media',
        'icon'     => 'audio',
        'defaults' => ['title' => 'Audio', 'trackId' => ''],
        'fields'   => [
            ['key' => 'title',   'type' => 'input', 'label' => t('field.title'), 'required' => false],
            ['key' => 'trackId', 'type' => 'input', 'label' => t('field.track_id'), 'hint' => t('field.track_id_hint'), 'preview' => 'soundcloud'],
        ],
    ],

    'embed' => [
        'label'    => t('block.embed'),
        'category' => 'media',
        'icon'     => 'audio',
        'defaults' => ['title' => '', 'url' => ''],
        'fields'   => [
            ['key' => 'title', 'type' => 'input', 'label' => t('field.title'), 'required' => false],
            ['key' => 'url',   'type' => 'input', 'label' => t('field.embed_url'), 'hint' => t('field.embed_url_hint')],
        ],
    ],

    'audio' => [
        'label'    => t('block.audio'),
        'category' => 'media',
        'icon'     => 'audio',
        'defaults' => ['title' => 'Audio', 'src' => ''],
        'fields'   => [
            ['key' => 'title', 'type' => 'input', 'label' => t('field.title'), 'required' => false],
            ['key' => 'src',   'type' => 'audio', 'label' => t('field.audio_file')],
        ],
    ],

    'card' => [
        'label'    => t('block.card'),
        'category' => 'cards',
        'icon'     => 'card',
        'defaults' => ['title' => 'New card', 'content' => 'Lorem ipsum dolor sit amet.', 'image' => ''],
        'fields'   => [
            ['key' => 'title',   'type' => 'input',    'label' => t('field.title'), 'required' => false],
            ['key' => 'content', 'type' => 'textarea', 'label' => t('field.description'), 'required' => false],
            ['key' => 'image',   'type' => 'image',    'label' => t('field.image_optional'), 'required' => false],
        ],
    ],

    'heading' => [
        'label'    => t('block.heading'),
        'category' => 'content',
        'icon'     => 'heading',
        'defaults' => ['text' => 'New heading', 'level' => 'h2', 'subtitle' => ''],
        'fields'   => [
            ['key' => 'text',     'type' => 'input',  'label' => t('field.heading_text')],
            ['key' => 'level',    'type' => 'select', 'label' => t('field.level'), 'options' => [
                ['value' => 'h1', 'label' => t('option.h1_page_title')],
                ['value' => 'h2', 'label' => t('option.h2_section')],
                ['value' => 'h3', 'label' => t('option.h3_subsection')],
                ['value' => 'h4', 'label' => t('option.h4_small')],
                ['value' => 'h5', 'label' => 'H5'],
                ['value' => 'h6', 'label' => 'H6'],
            ]],
            ['key' => 'subtitle', 'type' => 'input',  'label' => t('field.subtitle'), 'required' => false],
        ],
    ],

    'quote' => [
        'label'    => t('block.quote'),
        'category' => 'content',
        'icon'     => 'quote',
        'defaults' => ['text' => 'Lorem ipsum dolor sit amet.', 'attribution' => '', 'style' => 'default'],
        'fields'   => [
            ['key' => 'text',        'type' => 'textarea', 'label' => t('field.quote_text')],
            ['key' => 'attribution', 'type' => 'input',    'label' => t('field.attribution'), 'required' => false],
            ['key' => 'style',       'type' => 'select',   'label' => t('field.style'), 'options' => [
                ['value' => 'default', 'label' => t('option.default')],
                ['value' => 'large',   'label' => t('option.large')],
            ]],
        ],
    ],

    'image' => [
        'label'    => t('block.image'),
        'category' => 'media',
        'icon'     => 'image',
        'defaults' => ['src' => '', 'alt' => 'Image', 'caption' => 'Image caption', 'width' => 'full'],
        'fields'   => [
            ['key' => 'src',     'type' => 'image',    'label' => t('block.image')],
            ['key' => 'alt',     'type' => 'input',    'label' => t('field.alt_text')],
            ['key' => 'caption', 'type' => 'input',    'label' => t('field.caption'), 'required' => false],
            ['key' => 'credit',  'type' => 'input',    'label' => t('field.credit')],
            ['key' => 'width',   'type' => 'select', 'label' => t('field.width'), 'options' => $imageWidthOptions],
            ['key' => 'align',   'type' => 'select',   'label' => t('field.align'), 'options' => [
                ['value' => 'right',  'label' => t('option.align_right')],
                ['value' => 'left',   'label' => t('option.align_left')],
                ['value' => 'center', 'label' => t('option.align_center')],
            ]],
        ],
    ],

    'list' => [
        'label'    => t('block.list'),
        'category' => 'content',
        'icon'     => 'list',
        'defaults' => ['title' => 'New list', 'style' => 'bullet', 'content' => '<ul><li>Lorem ipsum dolor sit amet.</li></ul>'],
        'fields'   => [
            ['key' => 'title',   'type' => 'input',   'label' => t('field.title_optional'), 'required' => false],
            ['key' => 'style',   'type' => 'select',  'label' => t('field.style'), 'options' => [
                ['value' => 'bullet',   'label' => t('option.bullet_list')],
                ['value' => 'numbered', 'label' => t('option.numbered_list')],
            ]],
            ['key' => 'content', 'type' => 'wysiwyg', 'label' => t('field.list_items')],
        ],
    ],

    'divider' => [
        'label'    => t('block.divider'),
        'category' => 'layout',
        'icon'     => 'divider',
        'defaults' => [],
        'fields'   => [],
    ],

    'spacer' => [
        'label'    => t('block.spacer'),
        'category' => 'layout',
        'icon'     => 'spacer',
        'defaults' => ['height' => 'md'],
        'fields'   => [
            ['key' => 'height', 'type' => 'select', 'label' => t('field.height'), 'options' => [
                ['value' => 'sm', 'label' => t('option.small')],
                ['value' => 'md', 'label' => t('option.medium')],
                ['value' => 'lg', 'label' => t('option.large')],
                ['value' => 'xl', 'label' => t('option.extra_large')],
            ]],
        ],
    ],
];

// Newsletter sign-up: only offered while the module is switched on (includes/newsletter.php).
require_once __DIR__ . '/newsletter.php';
if (nibblyNewsletterModuleEnabled()) {
    $nibblyBlockTypes['newsletter'] = [
        'label' => t('newsletter.block_signup'), 'category' => 'content', 'icon' => 'newsletter',
        'defaults' => ['names' => 'no', 'button' => '', 'list' => ''],
        'fields' => [
            ['key' => 'names', 'type' => 'select', 'label' => t('newsletter.block_names'), 'options' => [['value' => 'no', 'label' => t('newsletter.no')], ['value' => 'yes', 'label' => t('newsletter.yes')]]],
            ['key' => 'button', 'type' => 'input', 'label' => t('newsletter.block_button')],
            ['key' => 'list', 'type' => 'select', 'label' => t('newsletter.block_list'), 'options' => array_merge([['value' => '', 'label' => '–']],
                array_map(static fn($list) => ['value' => $list['id'], 'label' => $list['name']], nibblyNewsletterLists()))],
        ],
    ];
}

return $nibblyBlockTypes;
