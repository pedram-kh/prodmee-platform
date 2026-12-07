<?php

// P4 run 2: texts the API writes for Content (the deal's project note; P8).
return [
    'deal_project_note' => 'From Prodmee Content · deal with :pen (:type)',
    'deal_project_format' => 'Format in Content: :name',
    'deal_project_genre' => 'Genre in Content: :name',
    'visibility' => ['public' => 'Public', 'gated' => 'Gated'],
    'pages' => ['offers' => 'Offers', 'counter' => 'counter', 'discover' => 'Discover'],
    'sicala' => [
        'confidentiality' => 'I will keep these materials confidential and use them only to evaluate this story.',
        'yes' => 'Yes',
        'no' => 'No',
    ],
    'lists' => [
        'too_many' => 'A list holds at most :max options.',
        'last_visible' => 'At least one option must stay visible.',
        'order_incomplete' => 'The new order must name every option once.',
        'name_taken' => 'Another option already has this name.',
        'not_offered' => 'This option is no longer offered. Choose another.',
    ],
    'deal_types' => [
        'option' => 'Option', 'buyout' => 'Buyout', 'shopping' => 'Shopping deal',
        'development' => 'Development', 'writing_fee' => 'Writing fee', 'profit_share' => 'Profit-share',
    ],
];
