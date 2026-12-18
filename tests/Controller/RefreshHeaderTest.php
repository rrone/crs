<?php

namespace Tests\Controller;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class RefreshHeaderTest extends TestCase
{
    public function testHighlightOnlyWhenOlderThanFourteenDays(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/../../templates'));
        $twig->addFunction(new TwigFunction('url', fn () => '/'));

        $context = [
            'env_banner' => '',
            'updated' => '2026-11-06 14:20 PST',
            'email' => 'test@example.com',
            'admin' => false,
            'issueTracker' => '/',
            'version' => 'test',
        ];
        $threshold = time() - 14 * 24 * 60 * 60;

        $recent = $twig->render('base.html.twig', $context + ['updatedTimestamp' => $threshold + 60]);
        $stale = $twig->render('base.html.twig', $context + ['updatedTimestamp' => $threshold - 60]);

        self::assertStringNotContainsString('crs-meta-item bg-warning', $recent);
        self::assertStringContainsString('crs-meta-item bg-warning', $stale);
        self::assertStringContainsString('2026-11-06 14:20 PST', $stale);
    }
}