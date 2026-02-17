<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'imgproxy Image Processing',
    'description' => 'Delegates TYPO3 image processing to an external imgproxy service. Enables slim Docker images without GraphicsMagick for Kubernetes HA setups.',
    'category' => 'system',
    'author' => 'dkd Internet Service GmbH',
    'author_email' => 'info@dkd.de',
    'state' => 'beta',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
