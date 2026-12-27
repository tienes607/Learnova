<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $notifications = $request->user()->notifications()->orderByDesc('id')->simplePaginate(15);

        return response()->view('notifications', ['notifications' => $notifications])
            ->header('Cache-Control', 'private, no-store');
    }

    public function markRead(Request $request, string $notification): RedirectResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return back(fallback: route('notifications.index'));
    }
}
