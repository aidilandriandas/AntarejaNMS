<?php

namespace Tests\Feature;

use App\Models\NotifyChannel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class NtfyChannelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tambah_kanal_ntfy(): void
    {
        $this->actingAs($this->user('admin'));
        $this->get(route('channels.create', ['type' => 'ntfy']))->assertOk()->assertSee('Alarm keras mulai')->assertSee('value="antareja-', false);

        $base = ['type' => 'ntfy', 'name' => 'Alarm HP', 'min_severity' => 'average', 'delay_minutes' => 0, 'enabled' => 1,
            'cfg' => ['server' => 'https://ntfy.sh', 'topic' => 'antareja-uji7x', 'token' => 'tk_abc', 'urgent_from' => 'high']];
        $this->post(route('channels.store'), array_replace_recursive($base, ['cfg' => ['topic' => 'ada spasi']]))->assertSessionHasErrors('cfg.topic');
        $this->post(route('channels.store'), $base)->assertRedirect();

        $c = NotifyChannel::where('name', 'Alarm HP')->firstOrFail();
        $this->assertSame('ntfy', $c->type);
        $this->assertSame('tk_abc', $c->config()['token']);
        $this->assertSame('topik antareja-uji7x di ntfy.sh', $c->target());
        $this->assertSame('••••••', $c->publicConfig()['token']);

        // token kosong saat ubah = tetap
        $this->put(route('channels.update', $c), array_replace_recursive($base, ['cfg' => ['token' => '', 'urgent_from' => 'disaster']]))->assertRedirect();
        $this->assertSame(['tk_abc', 'disaster'], [$c->fresh()->config()['token'], $c->fresh()->config()['urgent_from']]);
        $this->get(route('channels.index'))->assertSee('ntfy (alarm di aplikasi HP)');
    }
}
