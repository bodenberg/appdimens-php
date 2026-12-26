<?php

declare(strict_types=1);

namespace AppDimens\Tests\Symfony;

use AppDimens\Bridge\Symfony\AppDimensBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Environment;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new TwigBundle(), new AppDimensBundle()];
    }

    public function getProjectDir(): string
    {
        return sys_get_temp_dir() . '/appdimens-symfony-' . getmypid();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'x', 'test' => true, 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => false]]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('app_dimens', [
            'strategies' => ['scaled', 'auto'],
            'custom' => '{"strategies":[{"id":"brand","curve":{"type":"power","exponent":0.8}}]}',
            'compile_classes' => true,
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('page', '/page')->controller([$this, 'page']);
        $routes->add('json', '/json')->controller([$this, 'json']);
    }

    public function page(Request $request, Environment $twig): Response
    {
        $request->attributes->set('csp_nonce', 'n0nce');

        return new Response($twig->createTemplate(<<<'TWIG'
            <html><head>{{ appdimens_styles('n0nce') }}</head><body class="p:16sdp">
            <p id="a" style="{{ dimens({padding: '8sdp 16sdp', fontSize: '14ssp'}) }}">{{ '4sdp'|dimen }}</p></body></html>
            TWIG)->render());
    }

    public function json(): Response
    {
        return new JsonResponse(['html' => '</head><p class="p:16sdp">']);
    }
}
