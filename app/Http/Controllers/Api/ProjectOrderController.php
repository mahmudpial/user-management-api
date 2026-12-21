<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectOrder;
use Illuminate\Support\Facades\Storage;

class ProjectOrderController extends Controller
{
    public function download(string $download_token)
    {
        $order = ProjectOrder::query()
            ->where('download_token', hash('sha256', $download_token))
            ->with(['project:id,slug', 'pricingTier:id,file_path', 'refund:id,project_order_id'])
            ->first();

        if (! $order) {
            return response()->json(['status' => false, 'message' => 'Download link is invalid.'], 404);
        }

        if ($order->effectivePaymentStatus() === 'refunded') {
            return response()->json(['status' => false, 'message' => 'This order was refunded and is no longer available for download.'], 403);
        }

        if ($order->payment_status !== 'completed') {
            return response()->json(['status' => false, 'message' => 'Payment has not been completed.'], 403);
        }

        if (! $order->token_expires_at || $order->token_expires_at->isPast()) {
            return response()->json(['status' => false, 'message' => 'Download link has expired.'], 410);
        }

        $filePath = $order->pricingTier->file_path;
        $diskName = config('filesystems.project_disk', 'local');
        $disk = Storage::disk($diskName);

        if (blank($filePath) || ! $disk->exists($filePath)) {
            return response()->json(['status' => false, 'message' => 'The project download is unavailable.'], 404);
        }

        $order->increment('download_count');

        if ($diskName !== 'local' && method_exists($disk, 'temporaryUrl')) {
            try {
                $presignedUrl = $disk->temporaryUrl(
                    $filePath,
                    now()->addHours(12),
                    [
                        'ResponseContentDisposition' => 'attachment; filename="'.$order->project->slug.'-source-code.zip"',
                    ]
                );

                return redirect()->away($presignedUrl);
            } catch (\Throwable) {
                // fall back to stream download
            }
        }

        return $disk->download($filePath, $order->project->slug.'-source-code.zip');
    }
}
