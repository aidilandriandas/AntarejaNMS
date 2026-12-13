{{-- Satu job dalam daftar ringkas dashboard. $j = Job, $quick = tampilkan tombol cepat --}}
@php($due = $j->dueInfo())
<li class="job-item">
    <div class="job-main">
        <a class="job-title" href="{{ route('kerja.jobs.show', $j) }}">{{ $j->title }}</a>
        <div class="job-meta">
            <span class="badge plain {{ $j->priorityTone() }}">{{ $j->priorityLabel() }}</span>
            @if($j->status !== 'progress')<span class="badge {{ $j->statusTone() }}">{{ $j->statusLabel() }}</span>@endif
            @if($j->status === 'waiting' && $j->waiting_for)<span class="muted">menunggu {{ $j->waiting_for }}</span>@endif
            @if($due)<span class="job-due {{ $due[1] }}"><x-icon name="clock"/>{{ $due[0] }}</span>@endif
            <span class="muted">{{ $j->assignee?->name ?? 'belum ada PIC' }}{{ $j->site ? ', ' . $j->site->code : '' }}</span>
        </div>
        @if($j->status === 'progress')<div class="jbar" role="progressbar" aria-valuenow="{{ $j->progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres {{ $j->progress }}%"><span style="width:{{ $j->progress }}%"></span><b>{{ $j->progress }}%</b></div>@endif
    </div>
    @if(($quick ?? false) && auth()->user()->can('manage-devices'))
        @if($j->status === 'pending' || $j->status === 'waiting')
        <form method="post" action="{{ route('kerja.jobs.progress', $j) }}">@csrf<input type="hidden" name="status" value="progress"><button class="btn sm">Mulai</button></form>
        @elseif($j->status === 'progress')
        <form method="post" action="{{ route('kerja.jobs.progress', $j) }}">@csrf<input type="hidden" name="status" value="done"><button class="btn sm"><x-icon name="check"/>Selesai</button></form>
        @endif
    @endif
</li>
