<?php

declare(strict_types=1);

namespace Dkd\Imgproxy\Configuration;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Configuration DTO for imgproxy settings.
 * Reads from extension configuration with environment variable overrides.
 */
class ImgproxyConfiguration implements SingletonInterface
{
    private ?array $config = null;

    public function getUrl(): string
    {
        return $this->getEnvOrConfig('IMGPROXY_URL', 'imgproxyUrl', 'http://imgproxy:8080');
    }

    public function getKey(): string
    {
        return $this->getEnvOrConfig('IMGPROXY_KEY', 'imgproxyKey', '');
    }

    public function getSalt(): string
    {
        return $this->getEnvOrConfig('IMGPROXY_SALT', 'imgproxySalt', '');
    }

    public function getTimeout(): int
    {
        return (int)$this->getConfigValue('timeout', 10);
    }

    public function isFallbackToLocal(): bool
    {
        return (bool)$this->getConfigValue('fallbackToLocal', true);
    }

    public function getSourceUrlPrefix(): string
    {
        return $this->getEnvOrConfig('IMGPROXY_SOURCE_PREFIX', 'sourceUrlPrefix', 'local:///');
    }

    public function getSourceBasePath(): string
    {
        $basePath = $this->getConfigValue('sourceBasePath', '');
        if ($basePath === '') {
            $basePath = \TYPO3\CMS\Core\Core\Environment::getPublicPath() . '/';
        }
        return $basePath;
    }

    public function isSigningEnabled(): bool
    {
        return $this->getKey() !== '' && $this->getSalt() !== '';
    }

    public function isConfigured(): bool
    {
        return $this->getUrl() !== '';
    }

    private function getEnvOrConfig(string $envVar, string $configKey, string $default): string
    {
        $envValue = getenv($envVar);
        if ($envValue !== false && $envValue !== '') {
            return $envValue;
        }
        return (string)$this->getConfigValue($configKey, $default);
    }

    private function getConfigValue(string $key, mixed $default): mixed
    {
        if ($this->config === null) {
            try {
                $this->config = GeneralUtility::makeInstance(ExtensionConfiguration::class)
                    ->get('imgproxy');
            } catch (\Exception) {
                $this->config = [];
            }
        }
        return $this->config[$key] ?? $default;
    }
}
