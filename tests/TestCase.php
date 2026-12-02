<?php

namespace Tests;

use App\Models\Institution as InstitutionModel;
use App\Support\Institution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** The institution tests work in, unless they make others */
    protected ?InstitutionModel $institution = null;

    protected function setUp(): void
    {
        parent::setUp();

        Institution::set(null);
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            $this->institution = InstitutionModel::create([
                'name' => config('app.name'),
                'slug' => 'test',
                'type' => in_array(config('app.institution_type'), Institution::TYPES, true) ? config('app.institution_type') : 'university',
            ]);
            Institution::set($this->institution);
        }
    }

    protected function tearDown(): void
    {
        Institution::set(null);
        parent::tearDown();
    }

    /** Make the test institution a university, school or coaching centre */
    protected function useInstitutionType(string $type): void
    {
        config(['app.institution_type' => $type]);
        if ($this->institution) {
            $this->institution->update(['type' => $type]);
            Institution::set($this->institution);
        }
    }
}
