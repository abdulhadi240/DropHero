<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ContactUs;
use Illuminate\Support\Str;

class GeneralTaskController extends BaseController
{
    public function storeMessage(Request $request)
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name'  => 'required|string|max:100',
            'email'      => 'required|email|max:255',
            'subject'    => 'required|string|max:255',
            'message'    => 'required|string|max:2000',
        ]);

        $contact = ContactUs::create([
            'first_name' => Str::ucfirst($validated['first_name']),
            'last_name'  => Str::ucfirst($validated['last_name']),
            'email'      => $validated['email'],
            'subject'    => $validated['subject'],
            'message'    => trim($validated['message']),
            'ip_address' => $request->getClientIp(),
            'user_agent' => $request->header('User-Agent'),
        ]);

        return $this->successResponse([
            'status'  => 'success',
            'message' => 'Your message has been received.',
        ], 201);
    }
}
