@extends('layouts.app')
@section('title', 'Verifikasi Bibit')
@section('content')
<div class="page-heading"><div><h1>Verifikasi Bibit</h1><p>Periksa penawaran Mitra sebelum diterbitkan ke katalog Donatur.</p></div><a class="button secondary" href="{{ route('admin.catalog') }}">Pengelolaan Katalog</a></div>
<x-filters :statuses="['pending'=>'Menunggu verifikasi', 'revision'=>'Perlu perbaikan', 'approved'=>'Disetujui']"/>
@forelse($submissions as $submission)
<section class="panel">
<x-offer-submission-detail :submission="$submission"/>
@if($submission->status === 'pending')
<form method="post" action="{{ route('admin.offer-submissions.review', $submission) }}" class="form-stack">
@csrf
<label>Catatan Admin<textarea name="review_note" rows="3" maxlength="2000" placeholder="Wajib diisi jika meminta perbaikan."></textarea></label>
<div class="action-row">
<button class="button" name="decision" value="approved">Setujui &amp; Terbitkan Bibit</button>
<button class="button secondary" name="decision" value="revision">Kembalikan untuk Perbaikan</button>
</div>
</form>
@endif
</section>
@empty
<section class="panel"><x-empty title="Belum ada pengajuan bibit" text="Penawaran yang diajukan Mitra akan tampil di sini."/></section>
@endforelse
{{ $submissions->links() }}
@endsection
