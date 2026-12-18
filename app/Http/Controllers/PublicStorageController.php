<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicStorageController extends Controller
{
    public function evidence(Request $request, string $path): StreamedResponse
    {
        $relative = $this->normalizeRelativePath('evidence', $path);
        abort_unless(Storage::disk('public')->exists($relative), 404);

        return Storage::disk('public')->response($relative);
    }

    public function feedback(Request $request, string $path): StreamedResponse
    {
        $relative = $this->normalizeRelativePath('feedback', $path);
        abort_unless(Storage::disk('public')->exists($relative), 404);

        return Storage::disk('public')->response($relative);
    }

    private function normalizeRelativePath(string $folder, string $path): string
    {
        $path = str_replace('\\', '/', trim($path, '/'));
        $path = preg_replace('#/+#', '/', $path) ?? '';
        abort_if($path === '' || str_contains($path, '..') || str_contains($path, "\0"), 404);

        return $folder.'/'.$path;
    }
}
