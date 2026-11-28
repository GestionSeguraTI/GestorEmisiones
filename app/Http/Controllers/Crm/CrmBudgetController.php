<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Crm\CrmUserBudget;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CrmBudgetController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $years = CrmUserBudget::query()
            ->select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->values();
        $selectedYear = $request->integer('year') ?: ($years->first() ?: now()->year);

        $budgets = CrmUserBudget::query()
            ->with(['user:id,name,email,identificacion'])
            ->where('crm_user_budgets.year', $selectedYear)
            ->when($q !== '', function (Builder $query) use ($q) {
                $query->whereHas('user', function (Builder $userQuery) use ($q) {
                    $userQuery
                        ->where('name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('identificacion', 'like', "%{$q}%");
                });
            })
            ->join('users', 'users.id', '=', 'crm_user_budgets.user_id')
            ->orderBy('users.name')
            ->select('crm_user_budgets.*')
            ->paginate(20)
            ->withQueryString();

        $users = User::query()
            ->select(['id', 'name', 'email', 'identificacion'])
            ->orderBy('name')
            ->get();

        return Inertia::render('CRM/Budget/Index', [
            'filters' => ['q' => $q, 'year' => $selectedYear],
            'budgets' => $budgets,
            'users' => $users,
            'months' => CrmUserBudget::MONTHS,
            'years' => $years,
            'defaultYear' => now()->year,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateBudget($request);

        CrmUserBudget::create($data);

        return redirect()
            ->route('crm.buget.index', ['year' => $data['year']])
            ->with('success', 'Presupuesto CRM creado correctamente.');
    }

    public function update(Request $request, CrmUserBudget $crmUserBudget)
    {
        $data = $this->validateBudget($request, $crmUserBudget);

        $crmUserBudget->update($data);

        return redirect()
            ->route('crm.buget.index', ['year' => $data['year']])
            ->with('success', 'Presupuesto CRM actualizado correctamente.');
    }

    private function validateBudget(Request $request, ?CrmUserBudget $budget = null): array
    {
        $rules = [
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
                Rule::unique('crm_user_budgets', 'user_id')
                    ->where(fn ($query) => $query->where('year', $request->integer('year')))
                    ->ignore($budget?->id),
            ],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ];

        foreach (CrmUserBudget::MONTHS as $month) {
            $rules[$month] = ['required', 'numeric', 'min:0', 'max:9999999999.99'];
        }

        return $request->validate($rules);
    }
}
