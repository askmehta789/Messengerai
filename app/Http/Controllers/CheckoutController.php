<?php

namespace App\Http\Controllers;

use App\Models\CheckoutLink;
use App\Services\CheckoutService;
use Illuminate\Http\Request;

/** The public (no login) delivery-details form a customer fills in from a Messenger link. */
class CheckoutController extends Controller
{
    public function show(string $token)
    {
        $link = CheckoutLink::with('page')->where('token', $token)->firstOrFail();

        if ($link->status === 'submitted') {
            return view('checkout.done', ['link' => $link]);
        }
        if ($link->isExpired()) {
            return view('checkout.expired', ['link' => $link]);
        }

        return view('checkout.form', ['link' => $link, 'items' => $link->resolvedItems()]);
    }

    public function store(Request $request, string $token, CheckoutService $checkout)
    {
        $link = CheckoutLink::with('page')->where('token', $token)->firstOrFail();

        if ($link->status === 'submitted') {
            return view('checkout.done', ['link' => $link]);
        }
        abort_if($link->isExpired(), 410);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{7,30}$/'],
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
        ], [
            'phone.regex' => 'Enter a valid phone number.',
        ]);

        $checkout->submit($link, $data);

        return redirect()->route('checkout.show', $token);
    }
}
