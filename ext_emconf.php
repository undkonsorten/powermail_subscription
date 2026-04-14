<?php

/** @noinspection PhpUndefinedVariableInspection */
$EM_CONF[$_EXTKEY] = [
    'title' => 'Undkonsorten Powermail Subscription',
    'description' => 'Finisher to subscribe e.g. newsletter on a powermail form.',
    'category' => 'backend',
    'author' => 'undkonsorten',
    'author_email' => 'nowak@undkonsorten.com',
    'state' => 'beta',
    'uploadfolder' => '0',
    'createDirs' => '',
    'clearCacheOnLoad' => 1,
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-13.4.99',
            'registeraddress' => '6.1.5-0.0.0',
            'powermail' => '11.0.0-0.0.0',
        ],
    ],
];
