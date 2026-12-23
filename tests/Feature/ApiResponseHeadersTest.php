<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('application PHP files do not have leading output before <?php', function (): void {
    $directories = [
        base_path('app'),
        base_path('bootstrap'),
        base_path('config'),
        base_path('routes'),
    ];

    $offending = [];

    foreach ($directories as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            if ($contents !== false && ! str_starts_with($contents, '<?php')) {
                $offending[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }
    }

    expect($offending)->toBe([]);
});

test('public API endpoints return JSON content-type and CORS headers for allowed frontend origin', function (): void {
    $response = $this->withHeaders([
        'Origin' => 'https://www.pialsoftdev.me',
        'Accept' => 'application/json',
    ])->get('/api/reviews');

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertHeader('Access-Control-Allow-Origin', 'https://www.pialsoftdev.me')
        ->assertHeader('Access-Control-Allow-Credentials', 'true')
        ->assertExactJson([
            'status' => true,
            'data' => [],
        ]);
});
