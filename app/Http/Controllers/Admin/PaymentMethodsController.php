<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\PaymentMethodManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The system payment-method list (admin.payment_methods.manage). Shows whether a method is in use — a yes or
 * no only, never counts, amounts or who uses it (A1-01).
 */
class PaymentMethodsController extends Controller
{
    public function index(PaymentMethodManager $manager): View
    {
        $methods = PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.payment-methods.index', ['methods' => $methods, 'used' => array_flip($manager->inUse())]);
    }

    public function store(Request $request, PaymentMethodManager $manager): RedirectResponse
    {
        $data = $request->validateWithBag('create', ['name' => ['required', 'string', 'max:60']]);

        try {
            $manager->create($request->user(), $data['name']);
        } catch (FinanceRuleViolation $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()], 'create');
        }

        return back()->with('toasts', [['title' => 'Payment method added', 'message' => '', 'tone' => 'success']]);
    }

    public function update(Request $request, PaymentMethodManager $manager, string $id): RedirectResponse
    {
        $method = PaymentMethod::query()->findOrFail($id);
        $data = $request->validateWithBag('method-'.$id, [
            'name' => ['required', 'string', 'max:60'],
            'sort_order' => ['required', 'integer', 'between:0,9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $manager->update($request->user(), $method, $data['name'], (int) $data['sort_order'], $request->boolean('is_active'));
        } catch (FinanceRuleViolation $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()], 'method-'.$id);
        }

        return back()->with('toasts', [['title' => 'Payment method saved', 'message' => '', 'tone' => 'success']]);
    }

    public function destroy(Request $request, PaymentMethodManager $manager, string $id): RedirectResponse
    {
        $method = PaymentMethod::query()->findOrFail($id);

        try {
            $manager->delete($request->user(), $method);
        } catch (FinanceRuleViolation $e) {
            return back()->with('toasts', [['title' => 'Not deleted', 'message' => $e->getMessage(), 'tone' => 'warning']]);
        }

        return back()->with('toasts', [['title' => 'Payment method deleted', 'message' => '', 'tone' => 'success']]);
    }
}
