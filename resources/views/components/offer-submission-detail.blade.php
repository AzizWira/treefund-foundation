@props(['submission'])
<div class="panel-heading">
    <div><h2>{{ $submission->species }}</h2><p>{{ $submission->plot->name }} · {{ $submission->plot->location }}</p></div>
    <x-badge :status="$submission->status"/>
</div>
<div class="review-grid">
    <div>
        <img src="{{ asset('storage/'.$submission->photo) }}" alt="Foto {{ $submission->species }}" width="320" height="220" loading="lazy" style="max-width:100%;height:auto;border-radius:12px">
        <p style="white-space:pre-line">{{ $submission->description }}</p>
    </div>
    <div class="detail-list">
        <div><span>Kelompok tani</span><strong>{{ $submission->partner->group_name }}</strong></div>
        <div><span>Harga per pohon</span><strong>Rp {{ number_format($submission->price, 0, ',', '.') }}</strong></div>
        <div><span>Kapasitas lahan</span><strong>{{ number_format($submission->plot->capacity, 0, ',', '.') }} pohon</strong></div>
        <div><span>Sisa kuota lahan</span><strong>{{ number_format($submission->plot->available, 0, ',', '.') }} pohon</strong></div>
        @if($submission->review_note)<div><span>Catatan Admin</span><strong>{{ $submission->review_note }}</strong></div>@endif
        @if($submission->status === 'approved')<p>Penawaran telah diterbitkan. <a href="{{ route('catalog', ['q' => $submission->plot->name]) }}">Lihat di katalog</a></p>@endif
    </div>
</div>
