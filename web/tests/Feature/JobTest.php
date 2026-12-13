<?php

namespace Tests\Feature;

use App\Models\Job;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class JobTest extends TestCase
{
    use DatabaseTransactions;

    private function job(array $a = []): Job
    {
        $j = new Job;
        $j->forceFill($a + ['title' => 'Ganti switch pit 3', 'status' => 'pending', 'priority' => 'normal', 'progress' => 0])->save();

        return $j;
    }

    public function test_buat_job_mencatat_riwayat(): void
    {
        $u = $this->user('engineer');
        $r = $this->actingAs($u)->post(route('kerja.jobs.store'), [
            'title' => 'Tarik FO ke pos 2', 'description' => "Perlu 300 m kabel\nkoordinasi dengan sipil",
            'status' => 'pending', 'priority' => 'high', 'progress' => 0, 'due_date' => now()->addDays(2)->toDateString(),
            'assignee_id' => $u->id,
        ]);
        $job = Job::where('title', 'Tarik FO ke pos 2')->firstOrFail();
        $r->assertRedirect(route('kerja.jobs.show', $job));
        $this->assertSame($u->id, $job->created_by);
        $this->assertSame(1, $job->notes()->count());

        $this->get(route('kerja.jobs.show', $job))->assertOk()
            ->assertSee('Tarik FO ke pos 2')->assertSee('koordinasi dengan sipil')->assertSee('Job dibuat dengan status Pending.');
    }

    public function test_alur_status_mulai_menunggu_selesai(): void
    {
        $u = $this->user('engineer');
        $job = $this->job();
        $this->actingAs($u);

        $this->post(route('kerja.jobs.progress', $job), ['status' => 'progress', 'progress' => 30, 'note' => 'Kabel sudah datang'])
            ->assertSessionHas('ok');
        $job->refresh();
        $this->assertSame('progress', $job->status);
        $this->assertSame(30, $job->progress);
        $this->assertNotNull($job->started_at);
        $this->assertTrue($job->notes()->where('body', 'Kabel sudah datang')->exists());
        $this->assertTrue($job->notes()->where('kind', 'status')->exists());

        $this->post(route('kerja.jobs.progress', $job), ['status' => 'waiting', 'waiting_for' => 'Izin masuk area blasting']);
        $job->refresh();
        $this->assertSame('waiting', $job->status);
        $this->assertSame('Izin masuk area blasting', $job->waiting_for);

        $this->post(route('kerja.jobs.progress', $job), ['status' => 'done']);
        $job->refresh();
        $this->assertSame('done', $job->status);
        $this->assertSame(100, $job->progress);
        $this->assertNotNull($job->done_at);
        $this->assertNull($job->waiting_for);

        $this->post(route('kerja.jobs.progress', $job), ['status' => 'done'])->assertSessionHas('ok', 'Tidak ada yang berubah.');
    }

    public function test_dashboard_menghitung_dan_menampilkan_yang_telat(): void
    {
        $u = $this->user('engineer');
        $this->job(['title' => 'Job telat sekali', 'due_date' => now()->subDays(3)->toDateString()]);
        $this->job(['title' => 'Job sedang jalan', 'status' => 'progress', 'progress' => 60]);
        $this->job(['title' => 'Job baru beres', 'status' => 'done', 'progress' => 100, 'done_at' => now()->subDay()]);

        $this->actingAs($u)->get(route('kerja.dashboard'))->assertOk()
            ->assertSee('Perlu perhatian')->assertSee('Job telat sekali')->assertSee('lewat 3 hari')
            ->assertSee('Job sedang jalan')->assertSee('60%')->assertSee('Job baru beres')
            ->assertSee(route('kerja.jobs.create'));

        $this->get(route('dashboard'))->assertOk()->assertSee(route('kerja.dashboard'))->assertSee('job lewat tenggat');
    }

    public function test_daftar_tab_dan_filter_job_saya(): void
    {
        $u = $this->user('engineer');
        $this->job(['title' => 'Punya saya', 'assignee_id' => $u->id]);
        $this->job(['title' => 'Punya orang lain']);
        $this->job(['title' => 'Sudah selesai lama', 'status' => 'done', 'progress' => 100, 'done_at' => now()->subMonth()]);
        $this->actingAs($u);

        $this->get(route('kerja.jobs.index'))->assertOk()->assertSee('Punya saya')->assertSee('Punya orang lain')->assertDontSee('Sudah selesai lama');
        $this->get(route('kerja.jobs.index', ['pic' => 'saya']))->assertOk()->assertSee('Punya saya')->assertDontSee('Punya orang lain');
        $this->get(route('kerja.jobs.index', ['tab' => 'done']))->assertOk()->assertSee('Sudah selesai lama')->assertDontSee('Punya orang lain');
        $this->get(route('kerja.jobs.index', ['q' => 'orang']))->assertOk()->assertSee('Punya orang lain')->assertDontSee('Punya saya');
        $this->get(route('kerja.dashboard', ['saya' => 1]))->assertOk()->assertSee('Punya saya')->assertDontSee('Punya orang lain');
    }

    public function test_viewer_hanya_bisa_melihat(): void
    {
        $job = $this->job();
        $v = $this->user('viewer');
        $this->actingAs($v);

        $this->get(route('kerja.dashboard'))->assertOk()->assertDontSee(route('kerja.jobs.create'));
        $this->get(route('kerja.jobs.show', $job))->assertOk()->assertDontSee('Update progres');
        $this->post(route('kerja.jobs.store'), ['title' => 'x', 'status' => 'pending', 'priority' => 'normal', 'progress' => 0])->assertForbidden();
        $this->post(route('kerja.jobs.progress', $job), ['status' => 'done'])->assertForbidden();
        $this->assertSame('pending', $job->fresh()->status);
    }

    public function test_hapus_hanya_pembuat_atau_admin(): void
    {
        $owner = $this->user('engineer');
        $job = $this->job(['created_by' => $owner->id]);

        $other = $this->user('engineer');
        $this->actingAs($other)->delete(route('kerja.jobs.destroy', $job))->assertForbidden();
        $this->assertNotNull($job->fresh());

    }

    public function test_pembuat_bisa_hapus(): void
    {
        $owner = $this->user('engineer');
        $job = $this->job(['created_by' => $owner->id]);
        $this->actingAs($owner)->delete(route('kerja.jobs.destroy', $job))->assertRedirect(route('kerja.jobs.index'));
        $this->assertNull($job->fresh());
    }

    public function test_ubah_job(): void
    {
        $u = $this->user('engineer');
        $job = $this->job();
        $this->actingAs($u)->get(route('kerja.jobs.edit', $job))->assertOk();
        $this->put(route('kerja.jobs.update', $job), ['title' => 'Ganti switch pit 3 (core)', 'status' => 'progress', 'priority' => 'urgent', 'progress' => 10])
            ->assertRedirect(route('kerja.jobs.show', $job));
        $job->refresh();
        $this->assertSame('Ganti switch pit 3 (core)', $job->title);
        $this->assertSame('urgent', $job->priority);
        $this->assertNotNull($job->started_at);
    }
}
