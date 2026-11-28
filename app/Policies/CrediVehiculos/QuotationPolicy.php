<?php

namespace App\Policies\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\User;

class QuotationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cotizador.view');
    }

    public function view(User $user, Quotation $quotation): bool
    {
        return $user->can('cotizador.view') && $this->isVisibleTo($user, $quotation);
    }

    public function update(User $user, Quotation $quotation): bool
    {
        return $this->view($user, $quotation)
            && ! in_array(
                $quotation->status?->slug,
                config('credivehiculos.lifecycle.read_only_statuses', []),
                true,
            );
    }

    public function sendToSise(User $user, Quotation $quotation): bool
    {
        return $this->view($user, $quotation)
            && in_array(
                $quotation->status?->slug,
                config('credivehiculos.lifecycle.sise_sendable_statuses', []),
                true,
            );
    }

    public function cancel(User $user, Quotation $quotation): bool
    {
        return $user->can('cotizador.cancelar')
            && $this->view($user, $quotation)
            && in_array(
                $quotation->status?->slug,
                config('credivehiculos.lifecycle.cancelable_statuses', []),
                true,
            );
    }

    public function delete(User $user, Quotation $quotation): bool
    {
        return $user->can('cotizador.delete') && $this->view($user, $quotation);
    }

    private function isVisibleTo(User $user, Quotation $quotation): bool
    {
        $createdByCurrentUser = $quotation->getConnectionName() === 'mysql'
            ? $quotation->created_by_user_uuid === $user->uuid
            : (int) $quotation->created_by === (int) $user->id;

        return $user->can('cotizador.view.all')
            || $createdByCurrentUser;
    }
}
