<?php

namespace App\Http\Controllers;

use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class MiSeguroController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('MiSeguro/Index', [
            'title' => config('mi_seguro.title', 'Quiero mi seguro'),
            'subtitle' => config('mi_seguro.subtitle', ''),
            'guide' => config('mi_seguro.guide', ''),
            'share' => config('mi_seguro.share', ''),
            'privacy' => config('mi_seguro.privacy', ''),
            'highlights' => config('mi_seguro.highlights', []),
            'tags' => config('mi_seguro.tags', []),
            'buttons' => $this->buttons(),
        ]);
    }

    private function buttons(): Collection
    {
        return collect(config('mi_seguro.buttons', []))
            ->map(function (array $button): ?array {
                $name = trim((string) ($button['name'] ?? ''));
                $number = preg_replace('/\D+/', '', (string) ($button['number'] ?? ''));
                $message = trim((string) ($button['message'] ?? ''));

                if ($name === '' || $number === '' || $message === '') {
                    return null;
                }

                return [
                    'name' => $name,
                    'url' => "https://wa.me/{$number}?text=".rawurlencode($message),
                ];
            })
            ->filter()
            ->values();
    }
}
