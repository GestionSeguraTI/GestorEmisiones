<?php

namespace App\Services\CrediVehiculos;

use App\Models\Client;
use App\Models\CrediVehiculos\Quotation;
use App\Models\Product\Plan;
use App\Models\Product\Product;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuotationService
{
    public function __construct(
        private readonly QuotationStatusCatalogService $quotationStatuses,
        private readonly QuotationCancellationReasonCatalogService $cancellationReasons,
        private readonly QuotationActivityService $activity,
        private readonly QuotationAttachmentService $attachments,
        private readonly SyncQuotationToSiseService $siseSync,
    ) {}

    /** @return array{status: string, quotation_id: int|null, message: string|null} */
    public function checkExistingForNewProcess(
        string $identification,
        int $productId,
        ?int $ignoreQuotationId = null,
        ?string $connectionName = null,
    ): array {
        $connectionName ??= 'mysql';
        $ownerId = Client::on($connectionName)
            ->where('identification', $identification)
            ->value('id');

        if (! $ownerId) {
            return $this->noConflict();
        }

        $query = Quotation::on($connectionName)
            ->where('owner_id', $ownerId)
            ->where('pro_product_id', $productId)
            ->when($ignoreQuotationId, fn ($query) => $query->where('id', '<>', $ignoreQuotationId));

        $finalized = (clone $query)
            ->whereHas('status', fn ($status) => $status->where('slug', 'finalizado'))
            ->latest('id')
            ->first();

        if ($finalized) {
            return [
                'status'       => 'blocked',
                'quotation_id' => $finalized->id,
                'message'      => sprintf(
                    'El cliente indicado ya posee el seguro seleccionado, es la venta #%d, la misma está en estado "%s". No es posible crear una nueva venta de este seguro.',
                    $finalized->id,
                    $finalized->status?->description ?? 'Finalizado',
                ),
            ];
        }

        $active = (clone $query)
            ->whereHas('status', fn ($status) => $status->whereNotIn(
                'slug',
                config('credivehiculos.lifecycle.duplicate_ignored_statuses', []),
            ))
            ->latest('id')
            ->first();

        if (! $active) {
            return $this->noConflict();
        }

        return [
            'status'       => 'requires_confirmation',
            'quotation_id' => $active->id,
            'message'      => sprintf(
                'El cliente indicado ya posee el seguro seleccionado, es la venta #%d, la misma está en estado "%s". ¿Desea crear una nueva venta de este seguro?',
                $active->id,
                $active->status?->description ?? 'Pendiente',
            ),
        ];
    }

    public function createNew(
        Product $product,
        Client $owner,
        Client $payer,
        int $agencyId,
        int $paymentMethodId,
        bool $replaceExisting,
        User $user,
        string $connectionName = 'mysql',
    ): Quotation {
        abort_unless($connectionName === 'mysql', 404);
        if (! Product::on('core')->whereKey($product->id)->exists()) {
            throw ValidationException::withMessages(['product_id' => 'El producto de Core ya no está disponible.']);
        }

        return DB::connection($connectionName)->transaction(function () use (
            $product,
            $owner,
            $payer,
            $agencyId,
            $paymentMethodId,
            $replaceExisting,
            $user,
            $connectionName,
        ): Quotation {
            $baseQuery = Quotation::on($connectionName)
                ->with('status:id,slug')
                ->where('owner_id', $owner->id)
                ->where('pro_product_id', $product->id);

            $finalized = (clone $baseQuery)
                ->whereHas('status', fn ($status) => $status->where('slug', 'finalizado'))
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($finalized) {
                throw ValidationException::withMessages([
                    'owner.identification' => sprintf(
                        'El cliente indicado ya posee el seguro seleccionado, es la venta #%d, la misma está en estado "%s". No es posible crear una nueva venta de este seguro.',
                        $finalized->id,
                        $finalized->status?->description ?? 'Finalizado',
                    ),
                ]);
            }

            $existing = (clone $baseQuery)
                ->whereHas('status', fn ($status) => $status->whereNotIn(
                    'slug',
                    config('credivehiculos.lifecycle.duplicate_ignored_statuses', []),
                ))
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($existing && ! $replaceExisting) {
                throw ValidationException::withMessages([
                    'owner.identification' => sprintf(
                        'El cliente indicado ya posee el seguro seleccionado, es la venta #%d, la misma está en estado "%s". ¿Desea crear una nueva venta de este seguro?',
                        $existing->id,
                        $existing->status?->description ?? 'Pendiente',
                    ),
                ]);
            }

            if ($existing) {
                $this->rejectForNewProcess($existing, $user);
            }

            $quotation = Quotation::on($connectionName)->create(array_merge([
                'pro_product_id' => $product->id,
                'owner_id'       => $owner->id,
                'payer_id'       => $payer->id,
                'status_id'      => $this->quotationStatuses->idBySlug(
                    config('credivehiculos.lifecycle.initial_status', 'registro'),
                    $connectionName,
                ),
                'agency_id'         => $agencyId,
                'payment_method_id' => $paymentMethodId,
                'last_activity_at'  => now(),
            ], $this->userAuditFields($connectionName, 'created_by', $user)));

            $this->activity->record(
                quotation: $quotation,
                user: $user,
                event: 'created',
                description: 'Cotización creada en estado Registro.',
                metadata: [
                    'from_status' => null,
                    'to_status'   => 'registro',
                    'trigger'     => 'initial_data_saved',
                ],
            );

            return $quotation;
        });
    }

    public function cancel(Quotation $quotation, int $reasonId, string $note, User $user): void
    {
        $connectionName = $this->connectionFor($quotation);
        DB::connection($connectionName)->transaction(function () use ($quotation, $reasonId, $note, $user, $connectionName): void {
            $lockedQuotation = Quotation::on($connectionName)
                ->with('status:id,slug')
                ->lockForUpdate()
                ->findOrFail($quotation->id);

            $fromStatus = $lockedQuotation->status?->slug;
            if (! in_array(
                $fromStatus,
                config('credivehiculos.lifecycle.cancelable_statuses', []),
                true,
            )) {
                throw ValidationException::withMessages([
                    'quotation' => 'El estado actual de la cotización no permite cancelarla.',
                ]);
            }

            $lockedQuotation->update(array_merge([
                'status_id'              => $this->quotationStatuses->idBySlug('cancelado', $connectionName),
                'cancelled_at'           => now(),
                'cancellation_reason_id' => $reasonId,
                'cancellation_note'      => $note,
                'last_activity_at'       => now(),
            ], $this->userAuditFields($connectionName, 'cancelled_by', $user)));

            $this->activity->record(
                quotation: $lockedQuotation,
                user: $user,
                event: 'cancelled',
                description: 'Cotización cancelada.',
                metadata: [
                    'cancellation_reason_id' => $reasonId,
                    'note'                   => $note,
                    'from_status'            => $fromStatus,
                    'to_status'              => 'cancelado',
                    'trigger'                => 'manual_cancellation',
                ],
            );
        });
    }

    public function rejectForNewProcess(Quotation $quotation, User $user): void
    {
        $connectionName = $this->connectionFor($quotation);
        $reasonId = $this->cancellationReasons->idBySlug('rechazado-por-nuevo-proceso', $connectionName);
        $quotation->loadMissing('status:id,slug');
        $fromStatus = $quotation->status?->slug;

        $this->ensureTransitionAllowed($fromStatus, 'rechazado');

        $quotation->update(array_merge([
            'status_id'              => $this->quotationStatuses->idBySlug('rechazado', $connectionName),
            'cancelled_at'           => now(),
            'cancellation_reason_id' => $reasonId,
            'cancellation_note'      => 'Rechazado por nuevo proceso.',
            'last_activity_at'       => now(),
        ], $this->userAuditFields($connectionName, 'cancelled_by', $user)));

        $this->activity->record(
            quotation: $quotation,
            user: $user,
            event: 'rejected',
            description: 'Cotización rechazada por creación de un nuevo proceso.',
            metadata: [
                'reason'      => 'rechazado-por-nuevo-proceso',
                'from_status' => $fromStatus,
                'to_status'   => 'rechazado',
                'trigger'     => 'new_process_created',
            ],
        );
    }

    /** @return array{status: string, quotation_id: null, message: null} */
    private function noConflict(): array
    {
        return ['status' => 'none', 'quotation_id' => null, 'message' => null];
    }

    public function delete(Quotation $quotation, User $user): void
    {
        $connectionName = $this->connectionFor($quotation);
        DB::connection($connectionName)->transaction(function () use ($quotation, $user, $connectionName): void {
            $lockedQuotation = Quotation::on($connectionName)
                ->with('status:id,slug')
                ->lockForUpdate()
                ->findOrFail($quotation->id);

            if (! in_array(
                $lockedQuotation->status?->slug,
                config('credivehiculos.lifecycle.deletable_statuses', []),
                true,
            )) {
                throw ValidationException::withMessages([
                    'quotation' => 'El estado actual de la cotización no permite eliminarla.',
                ]);
            }

            $this->activity->record(
                quotation: $lockedQuotation,
                user: $user,
                event: 'deleted',
                description: 'Cotización eliminada.',
                metadata: ['status' => $lockedQuotation->status?->slug],
            );

            $lockedQuotation->delete();
        });
    }

    public function recordInitialUpdate(Quotation $quotation, User $user, array $metadata): void
    {
        $quotation->update(['last_activity_at' => now()]);
        $this->activity->record(
            quotation: $quotation,
            user: $user,
            event: 'customer_updated',
            description: 'Datos del propietario, pagador y forma de pago actualizados.',
            metadata: $metadata,
        );
    }

    public function recordPlanSelection(Quotation $quotation, Plan $plan, User $user): void
    {
        $validPlan = Plan::on('core')
            ->whereKey($plan->id)
            ->where('pro_product_id', $quotation->pro_product_id)
            ->where('status', true)
            ->exists();

        if (! $validPlan) {
            throw ValidationException::withMessages(['plan_id' => 'El plan no pertenece al producto de Core seleccionado.']);
        }

        $quotation->update(['plan_id' => $plan->id]);

        $this->activity->record(
            quotation: $quotation,
            user: $user,
            event: 'plan_selected',
            description: "Plan {$plan->name} seleccionado.",
            metadata: [
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
            ],
        );
    }

    public function recordDocumentGenerated(
        Quotation $quotation,
        User $user,
        string $documentType,
        string $filePublicId,
        string $targetStatus,
    ): void {
        $connectionName = $this->connectionFor($quotation);

        DB::connection($connectionName)->transaction(function () use (
            $quotation,
            $user,
            $documentType,
            $filePublicId,
            $targetStatus,
            $connectionName,
        ): void {
            $lockedQuotation = Quotation::on($connectionName)
                ->with('status:id,slug')
                ->lockForUpdate()
                ->findOrFail($quotation->id);
            $fromStatus = $lockedQuotation->status?->slug;

            if ($fromStatus !== $targetStatus) {
                $this->ensureTransitionAllowed($fromStatus, $targetStatus);
                $lockedQuotation->update([
                    'status_id' => $this->quotationStatuses->idBySlug($targetStatus, $connectionName),
                    'last_activity_at' => now(),
                ]);
                $this->activity->recordStatusChange(
                    quotation: $lockedQuotation,
                    user: $user,
                    fromStatus: $fromStatus,
                    toStatus: $targetStatus,
                    trigger: 'document_generated',
                    metadata: ['document_type' => $documentType, 'file_public_id' => $filePublicId],
                );
            } else {
                $lockedQuotation->update(['last_activity_at' => now()]);
            }

            $this->activity->record(
                quotation: $lockedQuotation,
                user: $user,
                event: 'document_generated',
                description: 'Documento de solicitud de seguro generado.',
                metadata: [
                    'document_type' => $documentType,
                    'file_public_id' => $filePublicId,
                    'status' => $targetStatus,
                ],
            );

            $quotation->status_id = $lockedQuotation->status_id;
            $quotation->last_activity_at = $lockedQuotation->last_activity_at;
            $quotation->unsetRelation('status');
        });
    }

    public function recordVehicleUpdate(Quotation $quotation, User $user, array $metadata): void
    {
        $quotation->loadMissing('status:id,slug');

        $this->activity->record(
            quotation: $quotation,
            user: $user,
            event: 'vehicle_credit_updated',
            description: 'Datos del vehículo y crédito actualizados.',
            metadata: $metadata,
        );

        if ($quotation->status?->slug === 'registro') {
            $this->transitionStatus(
                $quotation,
                'pendiente-respaldo',
                $user,
                'vehicle_data_saved',
            );

            return;
        }

        $quotation->update(['last_activity_at' => now()]);
    }

    public function recordAttachmentsUploaded(Quotation $quotation, User $user, array $documentTypes): void
    {
        $quotation->update(['last_activity_at' => now()]);
        $this->activity->record(
            quotation: $quotation,
            user: $user,
            event: 'attachments_uploaded',
            description: 'Respaldos de la cotización cargados.',
            metadata: ['document_types' => array_values(array_unique($documentTypes))],
        );
    }

    public function sendToSise(Quotation $quotation, User $user): array
    {
        $quotation->loadMissing(['status:id,slug', 'files.file']);
        $this->attachments->validateRequired($quotation);

        if (! in_array(
            $quotation->status?->slug,
            config('credivehiculos.lifecycle.sise_sendable_statuses', []),
            true,
        )) {
            throw ValidationException::withMessages([
                'quotation' => 'El estado actual de la cotización no permite enviarla a SISE.',
            ]);
        }

        $this->transitionStatus($quotation, 'pendiente', $user, 'sise_send_started');

        try {
            $result = $this->siseSync->sync($quotation->fresh(), $user);
            $this->activity->recordSiseResult($quotation, $user, $result);
            $this->transitionStatus(
                $quotation,
                $result['sent'] ? 'finalizado' : 'pendiente-envio-proveedor',
                $user,
                $result['sent'] ? 'sise_send_succeeded' : 'sise_send_failed',
                [
                    'result_status' => $result['status'] ?? null,
                    'message'       => $result['message'] ?? null,
                ],
            );

            return $result;
        } catch (Throwable $exception) {
            $this->transitionStatus(
                $quotation,
                'pendiente-envio-proveedor',
                $user,
                'sise_send_failed',
                ['message' => $exception->getMessage()],
            );

            throw $exception;
        }
    }

    public function expireInactive(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $cutoff = $now->copy()->subDays(max(
            1,
            (int) config('credivehiculos.lifecycle.inactivity.days', 30),
        ));
        $affectedStatuses = config(
            'credivehiculos.lifecycle.inactivity.affected_statuses',
            [],
        );
        $expired = 0;

        Quotation::on('mysql')
            ->whereHas('status', fn ($status) => $status->whereIn('slug', $affectedStatuses))
            ->where(function ($query) use ($cutoff): void {
                $query->where('last_activity_at', '<=', $cutoff)
                    ->orWhere(function ($fallback) use ($cutoff): void {
                        $fallback->whereNull('last_activity_at')->where('updated_at', '<=', $cutoff);
                    });
            })
            ->chunkById(100, function ($quotations) use (&$expired, $cutoff): void {
                foreach ($quotations as $quotation) {
                    if ($this->expireIfInactive($quotation, $cutoff)) {
                        $expired++;
                    }
                }
            });

        return $expired;
    }

    private function transitionStatus(
        Quotation $quotation,
        string $toStatus,
        ?User $user,
        string $trigger,
        array $metadata = [],
    ): void {
        $connectionName = $this->connectionFor($quotation);
        DB::connection($connectionName)->transaction(function () use ($quotation, $toStatus, $user, $trigger, $metadata, $connectionName): void {
            $lockedQuotation = Quotation::on($connectionName)
                ->with('status:id,slug')
                ->lockForUpdate()
                ->findOrFail($quotation->id);
            $fromStatus = $lockedQuotation->status?->slug;

            if ($fromStatus === $toStatus) {
                $lockedQuotation->update(['last_activity_at' => now()]);
                $quotation->setRelation('status', $lockedQuotation->status);

                return;
            }

            $this->ensureTransitionAllowed($fromStatus, $toStatus);

            $lockedQuotation->update([
                'status_id'        => $this->quotationStatuses->idBySlug($toStatus, $connectionName),
                'last_activity_at' => now(),
            ]);

            $this->activity->recordStatusChange(
                quotation: $lockedQuotation,
                user: $user,
                fromStatus: $fromStatus,
                toStatus: $toStatus,
                trigger: $trigger,
                metadata: $metadata,
            );

            $quotation->status_id = $lockedQuotation->status_id;
            $quotation->last_activity_at = $lockedQuotation->last_activity_at;
            $quotation->unsetRelation('status');
        });
    }

    private function expireIfInactive(Quotation $quotation, CarbonInterface $cutoff): bool
    {
        $connectionName = $this->connectionFor($quotation);
        return DB::connection($connectionName)->transaction(function () use ($quotation, $cutoff, $connectionName): bool {
            $lockedQuotation = Quotation::on($connectionName)
                ->with('status:id,slug')
                ->lockForUpdate()
                ->findOrFail($quotation->id);
            $fromStatus = $lockedQuotation->status?->slug;
            $affectedStatuses = config(
                'credivehiculos.lifecycle.inactivity.affected_statuses',
                [],
            );
            $lastActivity = $lockedQuotation->last_activity_at ?? $lockedQuotation->updated_at;

            if (
                ! in_array($fromStatus, $affectedStatuses, true)
                || ! $lastActivity
                || $lastActivity->gt($cutoff)
            ) {
                return false;
            }

            $this->ensureTransitionAllowed($fromStatus, 'caducado-por-inaccion');
            $lockedQuotation->update([
                'status_id'        => $this->quotationStatuses->idBySlug('caducado-por-inaccion', $connectionName),
                'last_activity_at' => now(),
            ]);
            $this->activity->recordStatusChange(
                quotation: $lockedQuotation,
                user: null,
                fromStatus: $fromStatus,
                toStatus: 'caducado-por-inaccion',
                trigger: 'inactivity_expired',
                metadata: ['inactive_since' => $lastActivity->toISOString()],
            );

            return true;
        });
    }

    private function ensureTransitionAllowed(?string $fromStatus, string $toStatus): void
    {
        $allowed = config("credivehiculos.lifecycle.transitions.{$fromStatus}", []);

        if (! in_array($toStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'quotation' => "No se permite cambiar el estado de {$fromStatus} a {$toStatus}.",
            ]);
        }
    }

    private function connectionFor(Quotation $quotation): string
    {
        return $quotation->getConnectionName() ?? 'mysql';
    }

    private function userAuditFields(string $connectionName, string $legacyColumn, User $user): array
    {
        $uuidColumn = $legacyColumn.'_user_uuid';
        if (Schema::connection($connectionName)->hasColumn('cot_quotations', $uuidColumn)) {
            return [$uuidColumn => $user->uuid];
        }

        return Schema::connection($connectionName)->hasColumn('cot_quotations', $legacyColumn)
            ? [$legacyColumn => $user->id]
            : [];
    }
}
