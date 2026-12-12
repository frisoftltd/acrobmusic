<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use Throwable;

/**
 * Renders PHP templates from the templates/ folder, optionally inside a layout.
 * Templates receive their data as local variables and escape with e().
 */
final class View
{
    public function __construct(private readonly string $dir)
    {
        require_once __DIR__ . '/functions.php';
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = null): string
    {
        // Templates include a partial by calling $partial('name', ['key' => 'value']) and echoing the result.
        $partial = function (string $name, array $vars = []) use (&$partial): string {
            return $this->capture('partials/' . $name, $vars + ['partial' => $partial]);
        };
        $data['partial'] = $partial;
        $content = $this->capture($template, $data);
        if ($layout === null) {
            return $content;
        }
        return $this->capture($layout, $data + ['content' => $content]);
    }

    /** @param array<string,mixed> $data */
    private function capture(string $template, array $data): string
    {
        if (!preg_match('#^[a-z0-9_]+(/[a-z0-9_]+)*$#', $template)) {
            throw new InvalidArgumentException("Bad template name {$template}");
        }
        $file = $this->dir . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new InvalidArgumentException("Template not found: {$template}");
        }
        $run = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__file;
                return (string) ob_get_clean();
            } catch (Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        };
        return $run($file, $data);
    }
}
