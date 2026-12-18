<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Serves the public images a clinic uploads: logos and pictures of categories, treatments and products. */
class MediaController extends Controller
{
    public function __invoke(int $branch, string $folder, string $file): Response
    {
        $path = "media/branches/{$branch}/{$folder}/{$file}";
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $file, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
