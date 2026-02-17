<?php

declare(strict_types=1);

use Dkd\Imgproxy\Resource\Processing\ImgproxyProcessor;

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['processors']['ImgproxyProcessor'] = [
    'className' => ImgproxyProcessor::class,
    'before' => ['LocalImageProcessor'],
];
