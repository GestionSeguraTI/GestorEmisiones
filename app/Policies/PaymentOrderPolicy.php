<?php

namespace App\Policies;

use App\Models\PaymentOrder;
use App\Models\User;

class PaymentOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payment_orders.view');
    }

    public function view(User $user, PaymentOrder $po): bool
    {
        return $user->can('payment_orders.view');
    }

    public function create(User $user): bool
    {
        return $user->can('payment_orders.create');
    }

    public function update(User $user, PaymentOrder $po): bool
    {
        return $user->can('payment_orders.create') || $user->can('payment_orders.admin');
    }

    public function uploadStage1(User $user, PaymentOrder $po): bool
    {
        return $user->can('payment_orders.upload_stage1');
    }

    public function uploadStage2(User $user, PaymentOrder $po): bool
    {
        return $user->can('payment_orders.upload_stage2');
    }

    public function uploadStage4(User $user, PaymentOrder $po): bool
    {
        return $user->can('payment_orders.upload_stage4');
    }

    /**
     * ✅ Aprobación parcial por FACTURA (invoice_xml_documents)
     * Se controla en controllers por status = STAGE_3_GERENCIA_APROB.
     */
    public function approveFactsStage2(User $user, PaymentOrder $po): bool
    {
        return $user->can('payment_orders.approve_facts_stage2');
    }

    public function admin(User $user): bool
    {
        return $user->can('payment_orders.admin');
    }
}
