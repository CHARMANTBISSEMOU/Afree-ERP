<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Crm\Tests\Support\ConversionFixtures;
use Afree\Crm\Tests\Support\CrmTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CrmShortcutTest extends TestCase
{
    use ConversionFixtures;
    use CrmTestHelpers;
    use RefreshDatabase;

    public function test_crm_shortcut_opens_the_real_form_without_bypassing_permissions(): void
    {
        $organization = $this->organization();
        $alias = '/espace/afree_crm/nouveau-prospect';

        $creator = $this->memberWith($organization, ['crm.lead.create']);
        $this->actAs($creator, $organization)->get($alias)->assertRedirectToRoute('crm.leads.create');
        $this->get(route('crm.leads.create'))->assertOk()->assertSee('Nouveau prospect');

        $reader = $this->memberWith($organization, ['crm.lead.read']);
        $this->actAs($reader, $organization)->get($alias)->assertRedirectToRoute('crm.leads.create');
        $this->get(route('crm.leads.create'))->assertForbidden();

        DB::table('base_module_installations')->where('organization_id', $organization)
            ->where('module_id', 'afree_crm')->update(['state' => 'installed']);
        $this->actAs($creator, $organization)->get($alias)->assertNotFound();
    }
}
