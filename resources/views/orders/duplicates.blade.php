<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Duplicate Entries • Order Importer</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
        <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">

        <style>
            body {
                font-family: 'Instrument Sans', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
                background-color: #f5f6fb;
            }

            .page-card {
                border: none;
                border-radius: 1rem;
                box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            }

            .breadcrumb-link {
                color: #0d6efd;
                text-decoration: none;
            }

            .breadcrumb-link:hover {
                text-decoration: underline;
            }
        </style>
    </head>
    <body>
        <div class="container py-5">
            <div class="mb-4">
                <a class="breadcrumb-link d-inline-flex align-items-center gap-2" href="{{ route('orders.index') }}">
                    <span aria-hidden="true">&larr;</span>
                    Back to dashboard
                </a>
            </div>

            <div class="card page-card mb-4">
                <div class="card-body p-4">
                    <div class="d-flex flex-column flex-md-row gap-3 align-items-md-center">
                        <div>
                            <h1 class="h4 mb-1">Duplicate entries</h1>
                            <p class="text-muted mb-0">File: <strong>{{ $orderImport->original_name }}</strong></p>
                        </div>
                        <div class="ms-md-auto text-md-end">
                            <div class="text-muted small">Import ID</div>
                            <div class="fw-semibold">{{ $orderImport->id }}</div>
                        </div>
                    </div>

                    <div class="row mt-4 gy-3">
                        <div class="col-sm-4">
                            <p class="text-muted text-uppercase small mb-1">Duplicates detected</p>
                            <p class="h5 mb-0">{{ number_format((int) $orderImport->duplicate_rows) }}</p>
                        </div>
                        <div class="col-sm-4">
                            <p class="text-muted text-uppercase small mb-1">Captured samples</p>
                            @php
                                $sampleCount = is_array($orderImport->duplicate_samples) ? count($orderImport->duplicate_samples) : 0;
                            @endphp
                            <p class="h5 mb-0">{{ number_format($sampleCount) }}</p>
                        </div>
                        <div class="col-sm-4">
                            <p class="text-muted text-uppercase small mb-1">Import status</p>
                            <p class="h5 mb-0 text-capitalize">{{ $orderImport->status?->value ?? 'pending' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            @if (! $hasDetailedReport)
                <div class="alert alert-info page-card" role="alert">
                    Detailed duplicate rows are only captured when the PHP fallback importer is used. Re-run the import with the fallback strategy to inspect duplicates here.
                </div>
            @else
                <div class="card page-card">
                    <div class="card-header d-flex flex-column flex-md-row gap-2 gap-md-0 align-items-md-center">
                        <div>
                            <h2 class="h5 mb-0">Duplicate rows</h2>
                            <p class="text-muted small mb-0">Filter, sort, and paginate through the captured duplicate entries.</p>
                        </div>
                        <div class="ms-md-auto text-muted small">
                            Showing up to {{ \App\DataTransferObjects\OrderImportReport::SAMPLE_LIMIT }} captured duplicates per import.
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="duplicate-table" class="table table-striped table-hover" style="width: 100%;">
                                <thead>
                                    <tr>
                                        <th>Order #</th>
                                        <th>Reason</th>
                                        <th>Row snapshot</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <script src="{{ asset('js/jquery-3.7.1.min.js') }}"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

        @if ($hasDetailedReport)
            <script>
                const escapeHtml = (value) => {
                    if (value === null || value === undefined) {
                        return '';
                    }

                    return String(value)
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#039;');
                };

                document.addEventListener('DOMContentLoaded', () => {
                    const duplicatesEndpoint = @js(route('orders.import.duplicates.data', $orderImport));

                    $('#duplicate-table').DataTable({
                        processing: true,
                        serverSide: true,
                        searchDelay: 250,
                        ajax: {
                            url: duplicatesEndpoint,
                        },
                        order: [[0, 'asc']],
                        columns: [
                            { data: 'order_id', name: 'order_id' },
                            { data: 'reason', name: 'reason' },
                            {
                                data: 'row_preview',
                                name: 'row_preview',
                                render: function (data) {
                                    return `<span class="text-break small">${escapeHtml(data ?? 'N/A')}</span>`;
                                },
                            },
                        ],
                        lengthMenu: [
                            [10, 25, 50, 100, -1],
                            [10, 25, 50, 100, 'All'],
                        ],
                    });
                });
            </script>
        @endif
    </body>
</html>
