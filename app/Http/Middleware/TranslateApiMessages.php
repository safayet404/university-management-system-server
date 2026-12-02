<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows API messages in Bangla when the app asks for it (Accept-Language: bn).
 *
 * Controllers and Laravel's validator keep writing English; this translates the
 * response's `message`, `errors` and import row errors on the way out, using
 * lang/bn.json. Keys may hold placeholders (":count students added."): the
 * English text is matched against them and the captured values are put into
 * the Bangla text, each translated too when bn.json knows it (e.g. "section").
 * A message with no match stays in English. It also switches the app locale
 * to bn for the request, so views (PDFs) translate their text with __().
 */
class TranslateApiMessages
{
    private static ?array $exact = null;
    private static ?array $patterns = null;

    public function handle(Request $request, Closure $next): Response
    {
        // Bangla also for text the app writes itself, e.g. printed PDFs (__() and lang/bn.json)
        // Set it every time: a long-lived worker must not keep the last request's language
        app()->setLocale(self::wantsBangla($request) ? 'bn' : config('app.fallback_locale', 'en'));

        $response = $next($request);

        if (! $response instanceof JsonResponse || ! self::wantsBangla($request)) {
            return $response;
        }

        $data = $response->getData(true);
        if (! is_array($data)) {
            return $response;
        }

        if (isset($data['message']) && is_string($data['message'])) {
            $data['message'] = self::translate($data['message']);
        }
        if (isset($data['errors']) && is_array($data['errors'])) {
            $data['errors'] = self::translateAll($data['errors']);
        }
        // Excel import: problems per row, in the preview and when a part is refused
        foreach (['rows', 'data.rows'] as $path) {
            $rows = data_get($data, $path);
            if (is_array($rows)) {
                foreach ($rows as $i => $row) {
                    if (isset($row['errors']) && is_array($row['errors'])) {
                        data_set($data, "{$path}.{$i}.errors", self::translateAll($row['errors']));
                    }
                }
            }
        }
        if (isset($data['data']['capacity_error']) && is_string($data['data']['capacity_error'])) {
            $data['data']['capacity_error'] = self::translate($data['data']['capacity_error']);
        }

        return $response->setData($data);
    }

    public static function wantsBangla(Request $request): bool
    {
        return str_starts_with(strtolower((string) $request->header('Accept-Language')), 'bn');
    }

    private static function translateAll(array $values): array
    {
        return array_map(fn ($v) => is_array($v) ? self::translateAll($v) : (is_string($v) ? self::translate($v) : $v), $values);
    }

    public static function translate(string $text): string
    {
        self::load();
        if (isset(self::$exact[$text])) {
            return self::$exact[$text];
        }
        foreach (self::$patterns as [$regex, $names, $bangla]) {
            if (preg_match($regex, $text, $m)) {
                $values = [];
                foreach ($names as $i => $name) {
                    $values[":{$name}"] = self::value($m[$i + 1]);
                }

                return strtr($bangla, $values);
            }
        }
        // "3 promoted, 2 graduated." — translate each part
        if (str_contains($text, ', ')) {
            $parts = explode(', ', rtrim($text, '.'));
            $done = array_map(fn ($p) => self::translate(lcfirst($p)), $parts);
            if ($done !== array_map('lcfirst', $parts)) {
                return implode(', ', $done) . (str_ends_with($text, '.') ? '।' : '');
            }
        }

        return $text;
    }

    /** A captured value: "section" → "শাখা", "class level id" → "শ্রেণি"; numbers and names stay. */
    private static function value(string $v): string
    {
        $found = self::$exact[$v] ?? self::$exact[strtolower($v)] ?? self::$exact[str_replace('_', ' ', $v)] ?? null;
        if ($found !== null) {
            return $found;
        }
        // "December 2026" → "ডিসেম্বর 2026"
        if (preg_match('/^([A-Z][a-z]+) (\d{4})$/', $v, $m) && isset(self::$exact[$m[1]])) {
            return self::$exact[$m[1]] . ' ' . $m[2];
        }

        return $v;
    }

    private static function load(): void
    {
        if (self::$exact !== null) {
            return;
        }
        $file = lang_path('bn.json');
        $all = is_file($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];

        self::$exact = [];
        self::$patterns = [];
        foreach ($all as $english => $bangla) {
            if (! preg_match_all('/:([a-z_]+)/i', $english, $found)) {
                self::$exact[$english] = $bangla;
                continue;
            }
            $regex = '/^' . preg_replace('/\\\\:([a-z_]+)/i', '(.+?)', preg_quote($english, '/')) . '$/su';
            $literal = strlen(preg_replace('/:([a-z_]+)/i', '', $english));
            self::$patterns[] = [$regex, $found[1], $bangla, $literal];
        }
        // The most specific pattern wins: "at least :min characters." before "at least :min."
        usort(self::$patterns, fn ($a, $b) => $b[3] <=> $a[3]);
    }
}
