<?php

declare(strict_types=1);

namespace App\Filament\AvatarProviders;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Generates self-contained corporate SVG initial avatars as base64 data URIs.
 *
 * Eliminates third-party network dependencies (ui-avatars.com), guarantees
 * 100% compatibility with strict CSP (`img-src 'self' data: blob:`), and
 * works reliably in offline/intranet enterprise environments.
 */
class LocalSvgAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $name = (string) Filament::getNameForDefaultAvatar($record);
        $initials = self::extractInitials($name);
        $safeInitials = htmlspecialchars($initials, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" width="128" height="128" role="img" aria-label="{$safeInitials}">
  <defs>
    <linearGradient id="inalumAvatarGrad" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#0A2F66" />
      <stop offset="100%" stop-color="#1E40AF" />
    </linearGradient>
  </defs>
  <rect width="128" height="128" rx="64" fill="url(#inalumAvatarGrad)" />
  <circle cx="64" cy="64" r="61" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="2" />
  <text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" fill="#FFFFFF" font-family="ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif" font-size="48" font-weight="700" letter-spacing="1">{$safeInitials}</text>
</svg>
SVG;

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public static function extractInitials(string $name): string
    {
        $segments = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($segments) || $segments === []) {
            return 'U';
        }

        $letters = [];
        foreach ($segments as $segment) {
            $cleaned = preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment);
            if (! is_string($cleaned) || $cleaned === '') {
                continue;
            }

            $letters[] = mb_strtoupper(mb_substr($cleaned, 0, 1, 'UTF-8'), 'UTF-8');

            if (count($letters) === 2) {
                break;
            }
        }

        if ($letters === []) {
            return 'U';
        }

        return implode('', $letters);
    }
}
