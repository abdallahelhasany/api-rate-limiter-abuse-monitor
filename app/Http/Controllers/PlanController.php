<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlanRequest;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Plan::class);

        return view('plans.index', [
            'plans' => Plan::query()->orderBy('id')->get(),
            'groups' => config('rate_limits.groups'),
            'userCounts' => User::query()->selectRaw('plan_id, count(*) as total')->groupBy('plan_id')->pluck('total', 'plan_id'),
        ]);
    }

    public function edit(Request $request, Plan $plan): View
    {
        $this->authorize('update', $plan);

        return view('plans.edit', [
            'plan' => $plan,
            'groups' => config('rate_limits.groups'),
        ]);
    }

    public function update(UpdatePlanRequest $request, Plan $plan): RedirectResponse
    {
        $limits = [];
        foreach (array_keys(config('rate_limits.groups')) as $group) {
            $limits[$group] = [
                'limit' => $request->integer("limits.{$group}.limit"),
                'window' => $request->integer("limits.{$group}.window"),
            ];
        }

        $plan->update([
            'name' => $request->string('name')->toString(),
            'description' => $request->input('description'),
            'limits' => $limits,
        ]);

        return redirect()->route('plans.index')->with('status', 'Limits for "'.$plan->name.'" updated.');
    }
}
