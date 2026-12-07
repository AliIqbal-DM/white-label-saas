<?php

namespace Tests\Tenancy;

use App\Jobs\ImportContactsJob;
use Laravel\Horizon\Tags;

/**
 * Horizon reads tags when the job is pushed. An import is pushed while the
 * tenant is initialized, so the tag needs a real tenant.
 */
class HorizonTagsTest extends TenantTestCase
{
    public function test_the_import_job_is_tagged_with_the_dispatching_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $job = new ImportContactsJob(1);

            $this->assertSame(['tenant:acme'], $job->tags());
            $this->assertSame(['tenant:acme'], Tags::for($job));
        });
    }

    public function test_the_import_job_has_no_tenant_tag_on_the_central_side(): void
    {
        $this->assertSame([], (new ImportContactsJob(1))->tags());
    }
}
