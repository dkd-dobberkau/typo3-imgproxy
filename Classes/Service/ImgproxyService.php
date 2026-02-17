<?php

declare(strict_types=1);

namespace Dkd\Imgproxy\Service;

use Dkd\Imgproxy\Configuration\ImgproxyConfiguration;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * HTTP client for communicating with an imgproxy service.
 * Handles URL building, HMAC signing, and HTTP requests.
 */
class ImgproxyService implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const SUPPORTED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'tiff', 'tif', 'bmp'];

    public function __construct(
        private readonly ImgproxyConfiguration $configuration,
        private readonly RequestFactory $requestFactory,
    ) {}

    /**
     * Process an image through imgproxy and return the processed binary data.
     *
     * @param string $sourceFilePath Absolute path to the source file
     * @param array $processingOptions imgproxy processing options (e.g., ['rs:fit:300:200', 'q:85'])
     * @return string Binary image data
     * @throws ImgproxyException
     */
    public function processImage(string $sourceFilePath, array $processingOptions): string
    {
        $sourceUrl = $this->buildSourceUrl($sourceFilePath);
        $processingPath = $this->buildProcessingPath($processingOptions, $sourceUrl);
        $signedPath = $this->signPath($processingPath);
        $fullUrl = rtrim($this->configuration->getUrl(), '/') . $signedPath;

        $this->logger?->debug('imgproxy request', ['url' => $fullUrl]);

        try {
            $response = $this->requestFactory->request($fullUrl, 'GET', [
                'timeout' => $this->configuration->getTimeout(),
                'http_errors' => false,
            ]);
        } catch (\Exception $e) {
            throw new ImgproxyException(
                'Failed to connect to imgproxy: ' . $e->getMessage(),
                1708000001,
                $e
            );
        }

        if ($response->getStatusCode() !== 200) {
            throw new ImgproxyException(
                sprintf(
                    'imgproxy returned HTTP %d for %s',
                    $response->getStatusCode(),
                    $fullUrl
                ),
                1708000002
            );
        }

        $body = $response->getBody()->getContents();
        if ($body === '') {
            throw new ImgproxyException('imgproxy returned empty response', 1708000003);
        }

        return $body;
    }

    /**
     * Check if imgproxy is reachable.
     */
    public function isAvailable(): bool
    {
        $healthUrl = rtrim($this->configuration->getUrl(), '/') . '/health';
        try {
            $response = $this->requestFactory->request($healthUrl, 'GET', [
                'timeout' => 3,
                'http_errors' => false,
            ]);
            return $response->getStatusCode() === 200;
        } catch (\Exception) {
            return false;
        }
    }

    public function isSupportedExtension(string $extension): bool
    {
        return in_array(strtolower($extension), self::SUPPORTED_EXTENSIONS, true);
    }

    /**
     * Translate TYPO3 processing configuration to imgproxy options.
     *
     * @param array $configuration TYPO3 task configuration (width, height, crop, etc.)
     * @return array imgproxy processing options
     */
    public function translateProcessingOptions(array $configuration): array
    {
        $options = [];

        // Handle crop area first (applied before resize)
        if (!empty($configuration['crop'])) {
            $cropOptions = $this->translateCrop($configuration['crop']);
            if ($cropOptions !== null) {
                $options[] = $cropOptions;
            }
        }

        // Handle resize
        $resizeOption = $this->translateResize($configuration);
        if ($resizeOption !== null) {
            $options[] = $resizeOption;
        }

        // Don't enlarge by default
        if (empty($configuration['noScale'])) {
            $options[] = 'el:0';
        }

        return $options;
    }

    /**
     * Build the source URL for imgproxy from a local file path.
     */
    private function buildSourceUrl(string $sourceFilePath): string
    {
        $basePath = $this->configuration->getSourceBasePath();
        $prefix = $this->configuration->getSourceUrlPrefix();

        // Replace local base path with configured prefix
        if (str_starts_with($sourceFilePath, $basePath)) {
            $relativePath = substr($sourceFilePath, strlen($basePath));
            return $prefix . ltrim($relativePath, '/');
        }

        // If path doesn't match base, use it as-is with prefix
        return $prefix . ltrim($sourceFilePath, '/');
    }

    /**
     * Build the processing path segment of the imgproxy URL.
     */
    private function buildProcessingPath(array $processingOptions, string $sourceUrl): string
    {
        $optionsPath = implode('/', $processingOptions);
        $encodedSource = '/plain/' . $sourceUrl;

        if ($optionsPath !== '') {
            return '/' . $optionsPath . $encodedSource;
        }

        return $encodedSource;
    }

    /**
     * Sign an imgproxy path using HMAC-SHA256.
     */
    private function signPath(string $path): string
    {
        if (!$this->configuration->isSigningEnabled()) {
            return '/insecure' . $path;
        }

        $keyBin = pack('H*', $this->configuration->getKey());
        $saltBin = pack('H*', $this->configuration->getSalt());

        $signature = hash_hmac('sha256', $saltBin . $path, $keyBin, true);
        $encodedSignature = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

        return '/' . $encodedSignature . $path;
    }

    /**
     * Translate TYPO3 crop configuration to imgproxy crop option.
     */
    private function translateCrop(mixed $crop): ?string
    {
        if (is_string($crop)) {
            $crop = json_decode($crop, true);
            if ($crop === null) {
                return null;
            }
            // TYPO3 crop format: {"default": {"cropArea": {"x": 0.1, "y": 0.1, "width": 0.8, "height": 0.8}}}
            // or {"x": 0, "y": 0, "width": 100, "height": 100}
            if (isset($crop['default']['cropArea'])) {
                $crop = $crop['default']['cropArea'];
            }
        }

        if (!is_array($crop)) {
            return null;
        }

        // If crop area uses relative values (0-1 range), we can't translate directly
        // imgproxy expects pixel values for crop
        $x = (int)($crop['x'] ?? 0);
        $y = (int)($crop['y'] ?? 0);
        $width = (int)($crop['width'] ?? 0);
        $height = (int)($crop['height'] ?? 0);

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        // imgproxy crop format: c:{width}:{height}:{gravity}:{offset_x}:{offset_y}
        // Using nowe (north-west) gravity with explicit offsets
        return sprintf('c:%d:%d:nowe:%d:%d', $width, $height, $x, $y);
    }

    /**
     * Translate TYPO3 resize parameters to imgproxy resize option.
     */
    private function translateResize(array $configuration): ?string
    {
        $width = $this->parseSize($configuration['width'] ?? '');
        $height = $this->parseSize($configuration['height'] ?? '');
        $maxWidth = (int)($configuration['maxWidth'] ?? 0);
        $maxHeight = (int)($configuration['maxHeight'] ?? 0);

        // Apply maxWidth/maxHeight constraints
        if ($maxWidth > 0 && ($width === 0 || $width > $maxWidth)) {
            $width = $maxWidth;
        }
        if ($maxHeight > 0 && ($height === 0 || $height > $maxHeight)) {
            $height = $maxHeight;
        }

        if ($width <= 0 && $height <= 0) {
            return null;
        }

        // Determine resize type
        $resizeType = 'fit';

        // Check for crop modifier in TYPO3 width/height (e.g., "300c")
        $rawWidth = (string)($configuration['width'] ?? '');
        $rawHeight = (string)($configuration['height'] ?? '');
        if (str_contains($rawWidth, 'c') || str_contains($rawHeight, 'c')) {
            $resizeType = 'fill';
        }
        // Check for minimum modifier (e.g., "300m")
        if (str_contains($rawWidth, 'm') || str_contains($rawHeight, 'm')) {
            $resizeType = 'fill';
        }

        return sprintf('rs:%s:%d:%d', $resizeType, $width, $height);
    }

    /**
     * Parse TYPO3 size value (can include modifiers like "300c", "300m", "300").
     */
    private function parseSize(string|int $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        return (int)preg_replace('/[^0-9]/', '', $value);
    }
}
