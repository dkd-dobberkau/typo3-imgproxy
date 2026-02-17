<?php

declare(strict_types=1);

namespace Dkd\Imgproxy\Tests\Unit\Service;

use Dkd\Imgproxy\Configuration\ImgproxyConfiguration;
use Dkd\Imgproxy\Service\ImgproxyService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\RequestFactory;

class ImgproxyServiceTest extends TestCase
{
    #[Test]
    public function isSupportedExtensionReturnsTrueForImages(): void
    {
        $service = $this->createService();

        self::assertTrue($service->isSupportedExtension('jpg'));
        self::assertTrue($service->isSupportedExtension('jpeg'));
        self::assertTrue($service->isSupportedExtension('png'));
        self::assertTrue($service->isSupportedExtension('gif'));
        self::assertTrue($service->isSupportedExtension('webp'));
        self::assertTrue($service->isSupportedExtension('avif'));
        self::assertTrue($service->isSupportedExtension('JPG'));
    }

    #[Test]
    public function isSupportedExtensionReturnsFalseForNonImages(): void
    {
        $service = $this->createService();

        self::assertFalse($service->isSupportedExtension('pdf'));
        self::assertFalse($service->isSupportedExtension('svg'));
        self::assertFalse($service->isSupportedExtension('doc'));
        self::assertFalse($service->isSupportedExtension(''));
    }

    #[Test]
    public function translateProcessingOptionsWithWidthAndHeight(): void
    {
        $service = $this->createService();

        $options = $service->translateProcessingOptions([
            'width' => 300,
            'height' => 200,
        ]);

        self::assertContains('rs:fit:300:200', $options);
        self::assertContains('el:0', $options);
    }

    #[Test]
    public function translateProcessingOptionsWithCropModifier(): void
    {
        $service = $this->createService();

        $options = $service->translateProcessingOptions([
            'width' => '300c',
            'height' => '200c',
        ]);

        self::assertContains('rs:fill:300:200', $options);
    }

    #[Test]
    public function translateProcessingOptionsWithMaxWidthMaxHeight(): void
    {
        $service = $this->createService();

        $options = $service->translateProcessingOptions([
            'maxWidth' => 800,
            'maxHeight' => 600,
        ]);

        self::assertContains('rs:fit:800:600', $options);
    }

    #[Test]
    public function translateProcessingOptionsWidthConstrainedByMaxWidth(): void
    {
        $service = $this->createService();

        $options = $service->translateProcessingOptions([
            'width' => 1200,
            'height' => 900,
            'maxWidth' => 800,
        ]);

        self::assertContains('rs:fit:800:900', $options);
    }

    #[Test]
    public function translateProcessingOptionsWithEmptyConfig(): void
    {
        $service = $this->createService();

        $options = $service->translateProcessingOptions([]);

        // Should only contain el:0 (no enlarge)
        self::assertNotEmpty($options);
        self::assertContains('el:0', $options);
        self::assertCount(1, $options);
    }

    #[Test]
    public function translateProcessingOptionsWithMinModifier(): void
    {
        $service = $this->createService();

        $options = $service->translateProcessingOptions([
            'width' => '300m',
            'height' => '200m',
        ]);

        self::assertContains('rs:fill:300:200', $options);
    }

    #[Test]
    public function translateProcessingOptionsWithCropArea(): void
    {
        $service = $this->createService();

        $cropJson = json_encode([
            'x' => 10,
            'y' => 20,
            'width' => 400,
            'height' => 300,
        ]);

        $options = $service->translateProcessingOptions([
            'width' => 200,
            'height' => 150,
            'crop' => $cropJson,
        ]);

        self::assertContains('c:400:300:nowe:10:20', $options);
        self::assertContains('rs:fit:200:150', $options);
    }

    #[Test]
    public function translateProcessingOptionsWithTypo3CropFormat(): void
    {
        $service = $this->createService();

        $cropJson = json_encode([
            'default' => [
                'cropArea' => [
                    'x' => 50,
                    'y' => 100,
                    'width' => 500,
                    'height' => 400,
                ],
            ],
        ]);

        $options = $service->translateProcessingOptions([
            'width' => 250,
            'height' => 200,
            'crop' => $cropJson,
        ]);

        self::assertContains('c:500:400:nowe:50:100', $options);
    }

    private function createService(): ImgproxyService
    {
        $configuration = $this->createMock(ImgproxyConfiguration::class);
        $configuration->method('getUrl')->willReturn('http://imgproxy:8080');
        $configuration->method('getKey')->willReturn('');
        $configuration->method('getSalt')->willReturn('');
        $configuration->method('getTimeout')->willReturn(10);
        $configuration->method('getSourceUrlPrefix')->willReturn('local:///');
        $configuration->method('getSourceBasePath')->willReturn('/var/www/html/public/');
        $configuration->method('isSigningEnabled')->willReturn(false);

        $requestFactory = $this->createMock(RequestFactory::class);

        return new ImgproxyService($configuration, $requestFactory);
    }
}
