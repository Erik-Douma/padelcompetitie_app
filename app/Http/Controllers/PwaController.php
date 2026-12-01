<?php

namespace App\Http\Controllers;

class PwaController extends Controller
{
    /** Vaste app-identiteit: id en start_url veranderen niet per competitie. */
    public function manifest()
    {
        $c = config('padel.colors');

        return response()->json([
            'id' => '/',
            'name' => config('padel.app_name'),
            'short_name' => config('padel.short_name'),
            'description' => 'Planning, beschikbaarheid en selectie voor de competitiewedstrijden.',
            'lang' => 'nl',
            'dir' => 'ltr',
            'start_url' => '/?bron=app',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => $c['primary'],
            'theme_color' => $c['primary'],
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Huisstijlkleuren als CSS-variabelen, uit config/padel.php. */
    public function theme()
    {
        $vars = collect(config('padel.colors'))
            ->filter(fn ($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $v))
            ->map(fn ($v, $k) => '  --c-'.str_replace('_', '-', $k).': '.$v.';')
            ->join("\n");
        $css = ":root {\n{$vars}\n}\n";

        return response($css, 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'ETag' => '"'.md5($css).'"',
        ]);
    }

    public function install()
    {
        return view('pwa.install');
    }
}
