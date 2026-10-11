@if(($overdueKoList ?? null)?->total() > 0)
    <div class="card mb-3 border-danger">
        <div class="card-header bg-danger text-white">
            <strong>KO Lewat Deadline dan Belum Selesai</strong>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>No KO</th>
                        <th>Deadline</th>
                        <th>Pelanggan</th>
                        <th>Sisa Step KO</th>
                        <th>Sisa Step Item</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($overdueKoList as $idx => $item)
                        <tr>
                            <td>{{ $overdueKoList->firstItem() + $idx }}</td>
                            <td>{{ $item['nomor_ko'] }}</td>
                            <td>{{ $item['tanggal_selesai']?->format('d-m-Y') ?? '-' }}</td>
                            <td>{{ $item['customer_name'] ?? '-' }}</td>
                            <td>{{ (int) ($item['unchecked_ko_steps'] ?? 0) }}</td>
                            <td>{{ (int) ($item['unchecked_item_steps'] ?? 0) }}</td>
                            <td>
                                <a href="{{ route('tracking-order', ['no_ko' => $item['nomor_ko'], 'cabang_id' => $filters['cabang_id'] ?? null, 'overdue_page' => request('overdue_page')]) }}" class="btn btn-sm btn-outline-primary">Buka</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-3">
                {{ $overdueKoList->links() }}
            </div>
        </div>
    </div>
@endif
