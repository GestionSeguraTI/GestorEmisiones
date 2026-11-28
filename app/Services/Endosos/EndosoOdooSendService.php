<?php

namespace App\Services\Endosos;

use App\Models\Endosos\EndosoContract;
use Throwable;

class EndosoOdooSendService
{
    public function __construct(
        private readonly EndosoReadinessService $readiness,
        private readonly EndosoOdooPayloadMapper $mapper,
        private readonly TandicorpContractClient $client,
        private readonly EndosoOdooErrorInterpreter $errors,
    ) {}

    /**
     * Envía solo los seleccionados. Los incompletos no salen a Odoo.
     *
     * @param  list<int>  $ids
     * @return list<array{id: int, codigo_externo: string, status: string, message: string}>
     */
    public function sendSelected(array $ids): array
    {
        $contracts = EndosoContract::query()
            ->with(['client', 'insured', 'payer', 'ramo', 'commissions', 'objects', 'installments'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $results = [];

        foreach ($ids as $id) {
            /** @var EndosoContract|null $contract */
            $contract = $contracts->get($id);
            if ($contract === null) {
                $results[] = $this->result((int) $id, '', 'error', 'El endoso no existe.');
                continue;
            }

            $blocked = $this->blockedBeforeSend($contract);
            if ($blocked !== null) {
                $results[] = $blocked;
                continue;
            }

            $missing = $this->readiness->missing($contract);
            if ($missing !== []) {
                $results[] = $this->result(
                    $contract->id,
                    $contract->codigo_externo,
                    'bloqueado',
                    'No se envió. '.implode(' ', $missing),
                );
                continue;
            }

            $results[] = $this->sendOne($contract);
        }

        return $results;
    }

    /**
     * Un contrato ya aceptado o marcado no vigente no vuelve a salir.
     * No escribe en la base.
     *
     * @return array{id: int, codigo_externo: string, status: string, message: string}|null
     */
    public function blockedBeforeSend(EndosoContract $contract): ?array
    {
        if ($contract->send_status === EndosoContract::SEND_SENT) {
            return $this->result(
                (int) $contract->id,
                (string) $contract->codigo_externo,
                'bloqueado',
                'Este endoso ya fue aceptado por Odoo. No se reenvía.',
            );
        }

        if ($contract->estado_contrato === 'no_vigente') {
            return $this->result(
                (int) $contract->id,
                (string) $contract->codigo_externo,
                'bloqueado',
                'No vigente no se envía a Odoo. El valor queda guardado en SGGS hasta confirmar que el contrato de integración lo admite.',
            );
        }

        return null;
    }

    /**
     * @return array{id: int, codigo_externo: string, status: string, message: string}
     */
    private function sendOne(EndosoContract $contract): array
    {
        try {
            $response = $this->client->postContracts([$this->mapper->toRow($contract)]);
        } catch (Throwable $e) {
            $detail = $this->safeMessage($e->getMessage());
            $contract->forceFill([
                'send_status' => EndosoContract::SEND_ERROR,
                'last_send_error' => $detail,
                'last_sent_at' => now(),
            ])->save();

            return $this->result($contract->id, $contract->codigo_externo, 'error', $detail);
        }

        if (! $response['ok']) {
            $detail = $this->errorDetail($response);
            $contract->forceFill([
                'send_status' => EndosoContract::SEND_ERROR,
                'last_send_error' => $detail,
                'last_sent_at' => now(),
            ])->save();

            return $this->result($contract->id, $contract->codigo_externo, 'error', $detail);
        }

        $body = $response['body'];
        $failed = $this->firstFailed($body);
        if ($failed !== null) {
            $detail = $this->safeMessage((string) ($failed['detail'] ?? $failed['error'] ?? 'Odoo rechazó la fila.'));
            $contract->forceFill([
                'send_status' => EndosoContract::SEND_ERROR,
                'last_send_error' => $detail,
                'last_sent_at' => now(),
            ])->save();

            return $this->result($contract->id, $contract->codigo_externo, 'error', $detail);
        }

        $processed = $this->firstProcessed($body);
        if ($processed === null || (int) ($body['total_procesados'] ?? 0) < 1) {
            $detail = 'HTTP 200 sin filas procesadas. No se marca como enviado.';
            $contract->forceFill([
                'send_status' => EndosoContract::SEND_ERROR,
                'last_send_error' => $detail,
                'last_sent_at' => now(),
            ])->save();

            return $this->result($contract->id, $contract->codigo_externo, 'error', $detail);
        }

        $contract->forceFill([
            'send_status' => EndosoContract::SEND_SENT,
            'odoo_contract_id' => $processed['contract_id'] ?? null,
            'odoo_movement_id' => $processed['movement_id'] ?? null,
            'odoo_contract_name' => $processed['contract_name'] ?? null,
            'last_send_error' => null,
            'last_sent_at' => now(),
        ])->save();

        $reference = trim(implode(' / ', array_filter([
            isset($processed['contract_id']) ? 'contract_id '.$processed['contract_id'] : null,
            isset($processed['movement_id']) ? 'movement_id '.$processed['movement_id'] : null,
        ])));

        return $this->result(
            $contract->id,
            $contract->codigo_externo,
            'enviado',
            $reference !== '' ? $reference : 'Enviado a Odoo.',
        );
    }

    /**
     * @return array{id: int, codigo_externo: string, status: string, message: string, errors: list<array<string, mixed>>}
     */
    private function result(int $id, string $code, string $status, string $message): array
    {
        return [
            'id' => $id,
            'codigo_externo' => $code,
            'status' => $status,
            'message' => $message,
            'errors' => in_array($status, ['enviado', 'incompleto', 'bloqueado'], true)
                ? []
                : $this->errors->interpret($message),
        ];
    }

    private function safeMessage(string $message): string
    {
        if (preg_match('/<\s*html|<\s*body|<\s*div|traceback|stack trace/i', $message) === 1) {
            return 'Odoo devolvió una respuesta interna que no se muestra.';
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function errorDetail(array $response): string
    {
        $body = $response['body'];
        if (isset($body['detail']) && is_string($body['detail'])) {
            return $this->safeMessage($body['detail']);
        }
        if (isset($body['error']) && is_string($body['error'])) {
            return $this->safeMessage($body['error']);
        }

        $status = (int) ($response['status'] ?? 0);
        if ($status === 401) {
            return 'Autenticación rechazada por Tandicorp (401).';
        }

        return 'Error HTTP '.$status.' al consumir Tandicorp.';
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null
     */
    private function firstProcessed(array $body): ?array
    {
        $rows = $body['procesados'] ?? [];

        return is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null
     */
    private function firstFailed(array $body): ?array
    {
        $rows = $body['fallidos'] ?? [];

        return is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    }
}
