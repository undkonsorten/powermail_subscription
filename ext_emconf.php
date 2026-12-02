<?php

/** @noinspection PhpUndefinedVariableInspection */
$EM_CONF[$_EXTKEY] = [
    'title' => 'Undkonsorten Powermail Subscription',
    'description' => 'Finisher to subscribe e.g. to a newsletter on a powermail form.',
    'category' => 'backend',
    'author' => 'undkonsorten',
    'author_email' => 'nowak@undkonsorten.com',
    'state' => 'stable',
    'uploadfolder' => '0',
    'createDirs' => '',
    'clearCacheOnLoad' => 1,
    'version' => '2.0.1',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.3.99',
            'powermail' => '13.0.0-14.99.99',
        ],
        'suggests' => [
            'registeraddress' => '6.1.5-0.0.0',
            'form_subscription' => '1.0.0-0.0.0',
        ],
    ],
];
