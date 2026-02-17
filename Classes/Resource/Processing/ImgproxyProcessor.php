<?php

declare(strict_types=1);

namespace Dkd\Imgproxy\Resource\Processing;

use Dkd\Imgproxy\Configuration\ImgproxyConfiguration;
use Dkd\Imgproxy\Service\ImgproxyException;
use Dkd\Imgproxy\Service\ImgproxyService;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Resource\Processing\ProcessorInterface;
use TYPO3\CMS\Core\Resource\Processing\TaskInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * FAL processor that delegates image processing to an external imgproxy service.
 *
 * Registered before LocalImageProcessor so it intercepts image tasks first.
 * Falls back gracefully when imgproxy is unavailable, allowing LocalImageProcessor
 * to handle the task instead.
 */
class ImgproxyProcessor implements ProcessorInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const SUPPORTED_TASK_TYPES = ['Image.CropScaleMask', 'Image.Preview'];

    public function __construct(
        private readonly ImgproxyConfiguration $configuration,
        private readonly ImgproxyService $imgproxyService,
    ) {}

    public function canProcessTask(TaskInterface $task): bool
    {
        if (!$this->configuration->isConfigured()) {
            return false;
        }

        $taskIdentifier = $task->getType() . '.' . $task->getName();
        if (!in_array($taskIdentifier, self::SUPPORTED_TASK_TYPES, true)) {
            return false;
        }

        $sourceFile = $task->getSourceFile();
        if (!$this->imgproxyService->isSupportedExtension($sourceFile->getExtension())) {
            return false;
        }

        return true;
    }

    public function processTask(TaskInterface $task): void
    {
        $sourceFile = $task->getSourceFile();
        $configuration = $task->getConfiguration();
        $processedFile = $task->getTargetFile();

        // Get the local path of the source file
        $storage = $sourceFile->getStorage();
        $sourceFilePath = $storage->getFileForLocalProcessing($sourceFile);

        // Translate TYPO3 configuration to imgproxy options
        $processingOptions = $this->imgproxyService->translateProcessingOptions($configuration);

        try {
            $imageData = $this->imgproxyService->processImage($sourceFilePath, $processingOptions);
        } catch (ImgproxyException $e) {
            $this->logger?->warning('imgproxy processing failed, falling back', [
                'file' => $sourceFile->getIdentifier(),
                'error' => $e->getMessage(),
            ]);

            if ($this->configuration->isFallbackToLocal()) {
                // Don't mark as executed — let LocalImageProcessor handle it
                return;
            }

            throw $e;
        }

        // Write processed image to temp file
        $tempFilePath = GeneralUtility::tempnam('imgproxy_');
        $extension = $sourceFile->getExtension();
        $tempFilePathWithExtension = $tempFilePath . '.' . $extension;
        rename($tempFilePath, $tempFilePathWithExtension);
        file_put_contents($tempFilePathWithExtension, $imageData);

        // Get dimensions of processed image
        $imageSize = getimagesize($tempFilePathWithExtension);
        $properties = [];
        if ($imageSize !== false) {
            $properties['width'] = $imageSize[0];
            $properties['height'] = $imageSize[1];
        }

        // Update the processed file
        $processedFile->updateProperties($properties);
        $processedFile->updateWithLocalFile($tempFilePathWithExtension);
        $task->setExecuted(true);

        // Clean up temp file
        @unlink($tempFilePathWithExtension);

        $this->logger?->info('Image processed via imgproxy', [
            'file' => $sourceFile->getIdentifier(),
            'width' => $properties['width'] ?? 'unknown',
            'height' => $properties['height'] ?? 'unknown',
        ]);
    }
}
