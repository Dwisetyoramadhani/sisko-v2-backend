<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(['success' => true, 'message' => 'Notifikasi pengguna', 'data' => $request->user()->notifications()->latest()->paginate(25)]);
    }

    public function markRead(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return response()->json(['success' => true, 'message' => 'Notifikasi ditandai telah dibaca', 'data' => null]);
    }
}
