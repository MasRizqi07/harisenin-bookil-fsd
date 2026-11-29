<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Build a LIKE/ILIKE substring pattern from request search input with wildcards escaped.
     */
    protected function searchLikePattern(Request $request, string $key = 'search'): ?string
    {
        $term = trim((string) $request->input($key, ''));
        if ($term === '') {
            return null;
        }

        $escaped = strtr($term, [
            '\\' => '\\\\',
            '%' => '\%',
            '_' => '\_',
        ]);

        return '%'.$escaped.'%';
    }
}
