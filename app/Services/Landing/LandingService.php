<?php

namespace App\Services\Landing;

class LandingService
{
    /** Imágenes opcionales: si el archivo no existe, el front muestra un marcador. */
    private const IMAGES = [
        'logoAfs' => 'images/landing/logo-afs.png',
        'logoGs'  => 'images/landing/logo-gestion-segura.png',
        'hero'    => 'images/landing/hero.jpg',
        'plan'    => 'images/landing/plan.jpg',
        'cta'     => 'images/landing/cta.jpg',
    ];

    /**
     * Datos que consume la página Landing.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return [
            'contactUrl' => $this->contactUrl(),
            'countries'  => config('landing.countries'),
            'plans'      => config('landing.plans'),
            'stats'      => config('landing.stats'),
            'faqs'       => config('landing.faqs'),
            'images'     => $this->images(),
        ];
    }

    public function contactUrl(): string
    {
        return 'mailto:'.config('landing.contact_email')
            .'?subject='.rawurlencode((string) config('landing.contact_subject'))
            .'&body='.rawurlencode((string) config('landing.contact_body'));
    }

    /** @return array<string, string|null> */
    private function images(): array
    {
        return collect(self::IMAGES)
            ->map(fn (string $path) => file_exists(public_path($path)) ? asset($path) : null)
            ->all();
    }
}
