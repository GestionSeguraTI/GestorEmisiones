<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Mail\ReclamoCreadoMail;
use App\Models\Reclamo;
use App\Http\Requests\StoreReclamoRequest;
use Inertia\Inertia;

use Illuminate\Support\Facades\Mail;

class FormController extends Controller
{
    public function reclamo() {
        return inertia('Forms/FormReclamo');
    }

    public function storeReclamo(\App\Http\Requests\StoreReclamoRequest $request)
    {
        $reclamo = Reclamo::create([
            ...$request->validated(),
            'status' => 'nuevo',
        ]);

        $to = config('reclamos.to');
        $cc = config('reclamos.cc');

        $mail = \Illuminate\Support\Facades\Mail::to($to);
        if (!empty($cc)) $mail->cc($cc);

        $mail->send(new ReclamoCreadoMail($reclamo));

        return response()->json([
            'ok' => true,
            'id' => $reclamo->id,
            'message' => 'Reclamo enviado correctamente.',
        ], 201);
    }

}
