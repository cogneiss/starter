<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\BrandPalette;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts the current organization's derived palette in the root template, the
 * same way the appearance cookie gets there.
 *
 * It has to be the root template rather than a shared Inertia prop: props
 * arrive with the page, so a palette applied from one would repaint the
 * interface a moment after the reader already saw it in the wrong colours.
 */
final readonly class HandleBrand
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organization = resolve(OrganizationContext::class)->get();

        View::share('brandAliases', $this->aliases($organization));

        View::share('brand', BrandPalette::from(
            $organization instanceof Organization && $organization->brand_primary_color !== null
                ? $organization->brand_primary_color
                : BrandPalette::DEFAULT_PRIMARY,
            $organization instanceof Organization && $organization->brand_accent_color !== null
                ? $organization->brand_accent_color
                : BrandPalette::DEFAULT_ACCENT,
        ));

        return $next($request);
    }

    /**
     * Points the interface's own tokens at the derived palette, but only for a
     * colour the organization saved, so the others keep the neutral look.
     *
     * Known limit: --brand-primary is only guaranteed 3:1 on the page
     * background, so text drawn in `text-primary` may miss 4.5:1. Upgrade path:
     * a separate readable-on-surface token for text.
     *
     * @return array<string, string>
     */
    private function aliases(mixed $organization): array
    {
        $aliases = [];

        if (! $organization instanceof Organization) {
            return $aliases;
        }

        if ($organization->brand_primary_color !== null) {
            $aliases = [
                'primary' => 'var(--brand-primary)',
                'sidebar-primary' => 'var(--brand-primary)',
                'primary-foreground' => 'var(--brand-on-primary)',
                'sidebar-primary-foreground' => 'var(--brand-on-primary)',
                'ring' => 'var(--brand-primary)',
                'chart-1' => 'var(--brand-primary)',
            ];
        }

        if ($organization->brand_accent_color !== null) {
            $aliases['chart-3'] = 'var(--brand-accent)';
        }

        return $aliases;
    }
}
