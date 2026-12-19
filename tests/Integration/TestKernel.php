<?php

declare(strict_types=1);

namespace PSX\ApiBundle\Tests\Integration;

use PSX\Api\ScannerInterface;
use PSX\ApiBundle\PSXApiBundle;
use PSX\ApiBundle\Tests\Integration\Controller\InputController;
use PSX\ApiBundle\Tests\Integration\Controller\TestController;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Minimal Symfony application which only registers the framework and the API bundle
 */
class TestKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public function __construct(private readonly string $directory, bool $debug = true)
    {
        parent::__construct('test', $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new PSXApiBundle();
    }

    public function getProjectDir(): string
    {
        return $this->directory;
    }

    public function getCacheDir(): string
    {
        return $this->directory . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->directory . '/log';
    }

    public function process(ContainerBuilder $container): void
    {
        // the scanner is private, we make it accessible to test the generated specification
        $container->getAlias(ScannerInterface::class)->setPublic(true);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
        ]);

        $container->extension('psx_api', [
            'base_url' => 'http://127.0.0.1',
        ]);

        // keeps the request log out of the test output and allows to inspect it
        $container->services()->set('logger', MemoryLogger::class)->public();

        $container->services()
            ->set(TestController::class)
            ->autowire()
            ->autoconfigure()
            ->tag('controller.service_arguments');

        $container->services()
            ->set(InputController::class)
            ->autowire()
            ->autoconfigure()
            ->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(TestController::class, 'attribute');
        $routes->import(InputController::class, 'attribute');
    }
}
