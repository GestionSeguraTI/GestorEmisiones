<?php

namespace App\Services\Endosos;

/**
 * Desglose compartido de endosos.
 * Superintendencia 3,5 %, seguro campesino 0,5 % y derechos de emisión 0,50
 * salen de la prima neta. El IVA sigue en blanco: su tasa no está confirmada.
 * La comisión no entra en la cartera.
 */
class EndosoFinancialCalculator
{
    /**
     * @param  array<string, mixed>  $profile
     * @return array{
     *     prima_neta: float,
     *     supercias: float,
     *     campesino: float,
     *     derechos: float,
     *     iva: float,
     *     otros: float,
     *     cartera_total: float,
     *     commission: float,
     *     commission_percentage: float
     * }
     */
    public static function fromGrossPremium(float $primaBase, array $profile): array
    {
        $divisor = (float) ($profile['premium_divisor'] ?? 1.04);
        $superRate = (float) ($profile['superintendencia_rate'] ?? 0.035);
        $campesinoRate = (float) ($profile['seguro_campesino_rate'] ?? 0.005);
        $commissionPercentage = (float) ($profile['commission_percentage'] ?? 12);
        $emissionRights = (float) ($profile['emission_rights'] ?? 0.50);
        $iva = (float) ($profile['iva'] ?? 0);
        $otros = (float) ($profile['otros'] ?? 0);

        $primaNeta = $divisor > 0 ? round($primaBase / $divisor, 2) : 0.0;
        $supercias = round($primaNeta * $superRate, 2);
        $campesino = round($primaNeta * $campesinoRate, 2);

        return [
            'prima_neta' => $primaNeta,
            'supercias' => $supercias,
            'campesino' => $campesino,
            'derechos' => $emissionRights,
            'iva' => $iva,
            'otros' => $otros,
            'cartera_total' => round($primaNeta + $supercias + $campesino + $emissionRights + $iva + $otros, 2),
            'commission' => self::commission($primaNeta, $commissionPercentage),
            'commission_percentage' => $commissionPercentage,
        ];
    }

    public static function commission(float $primaNeta, float $percentage): float
    {
        return round($primaNeta * ($percentage / 100), 2);
    }

    /**
     * Recargos sobre una prima neta ya conocida. No recalcula la comisión.
     *
     * @param  array<string, mixed>  $profile
     * @return array{
     *     supercias: float,
     *     campesino: float,
     *     derechos: float,
     *     cartera_total: float
     * }
     */
    public static function chargesFromNetPremium(float $primaNeta, array $profile = []): array
    {
        $superRate = (float) ($profile['superintendencia_rate'] ?? 0.035);
        $campesinoRate = (float) ($profile['seguro_campesino_rate'] ?? 0.005);
        $derechos = (float) ($profile['emission_rights'] ?? 0.50);
        $supercias = round($primaNeta * $superRate, 2);
        $campesino = round($primaNeta * $campesinoRate, 2);

        return [
            'supercias' => $supercias,
            'campesino' => $campesino,
            'derechos' => $derechos,
            'cartera_total' => round($primaNeta + $supercias + $campesino + $derechos, 2),
        ];
    }
}
