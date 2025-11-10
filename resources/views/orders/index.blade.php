<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Order Importer</title>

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

            .page-card .card-header {
                border-bottom: none;
                background: transparent;
            }

            .stat-pill {
                font-size: 0.9rem;
                padding: 0.25rem 0.75rem;
                border-radius: 999px;
                background-color: rgba(13, 110, 253, 0.1);
                color: #0d6efd;
            }

            .filters-grid {
                display: grid;
                gap: 1rem;
            }

            @media (min-width: 768px) {
                .filters-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            .datatable-container table thead {
                background-color: #0d6efd;
                color: #fff;
            }
        </style>
    </head>
    <body>
        <div class="container py-5">
            <div class="d-flex flex-column flex-md-row align-items-md-center mb-4">
                <div>
                    <h1 class="h3 mb-2">Order Importer</h1>
                    <p class="text-muted mb-0">Upload CSV files and explore your data instantly.</p>
                </div>
                <div class="ms-md-auto mt-3 mt-md-0">
                    <span class="stat-pill">Total Orders: {{ number_format($orderCount) }}</span>
                </div>
            </div>

            @if (! ($ordersReady ?? false))
                <div class="alert alert-warning d-flex gap-2 align-items-center" role="alert">
                    <span class="fw-semibold">Heads up:</span>
                    <span>The orders table hasn't been created yet. Run <code>php artisan migrate</code> to enable imports and listing.</span>
                </div>
            @endif

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card page-card h-100">
                        <div class="card-header">
                            <h2 class="h5 mb-0">Import Orders</h2>
                        </div>
                        <div class="card-body">
                            <form id="import-form" action="{{ route('orders.import') }}" method="POST" enctype="multipart/form-data" novalidate>
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">CSV File</label>
                                    <input type="file" name="file" class="form-control" accept=".csv,text/csv,text/plain" required>
                                    <div class="form-text">The file should contain the columns defined in the sample template.</div>
                                </div>
                                <button type="submit" class="btn btn-primary w-100 d-flex align-items-center justify-content-center gap-2" id="import-submit">
                                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true" id="import-spinner"></span>
                                    <span>Import Orders</span>
                                </button>
                                <div id="upload-progress-wrapper" class="mt-3 d-none">
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span id="upload-progress-label">Preparing upload...</span>
                                        <span id="upload-progress-value">0%</span>
                                    </div>
                                    <div class="progress" aria-label="Upload progress">
                                        <div
                                            class="progress-bar progress-bar-striped progress-bar-animated"
                                            id="upload-progress-bar"
                                            style="width: 0%"
                                            role="progressbar"
                                            aria-valuemin="0"
                                            aria-valuemax="100"
                                            aria-valuenow="0"
                                        >0%</div>
                                    </div>
                                </div>
                                <div class="mt-4 d-none border rounded-3 p-3 bg-white shadow-sm" id="import-progress-card" aria-live="polite">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h3 class="h6 mb-1" id="import-progress-title">No active import</h3>
                                            <p class="text-muted small mb-0" id="import-progress-subtitle">Waiting for upload...</p>
                                        </div>
                                        <span class="badge bg-secondary" id="import-progress-status">Pending</span>
                                    </div>
                                    <div class="progress mb-3" aria-label="Import progress">
                                        <div
                                            class="progress-bar progress-bar-striped progress-bar-animated"
                                            id="import-progress-bar"
                                            role="progressbar"
                                            style="width: 0%"
                                            aria-valuemin="0"
                                            aria-valuemax="100"
                                            aria-valuenow="0"
                                        >
                                            0%
                                        </div>
                                    </div>
                                    <div class="row row-cols-2 row-cols-md-3 g-3 text-center small">
                                        <div class="col">
                                            <div class="text-muted text-uppercase fw-semibold">Total</div>
                                            <div class="fw-bold" id="import-progress-total">-</div>
                                        </div>
                                        <div class="col">
                                            <div class="text-muted text-uppercase fw-semibold">Processed</div>
                                            <div class="fw-bold" id="import-progress-processed">-</div>
                                        </div>
                                        <div class="col">
                                            <div class="text-muted text-uppercase fw-semibold">Pending</div>
                                            <div class="fw-bold" id="import-progress-pending">-</div>
                                        </div>
                                        <div class="col">
                                            <div class="text-muted text-uppercase fw-semibold">Inserted</div>
                                            <div class="fw-bold" id="import-progress-inserted">-</div>
                                        </div>
                                        <div class="col">
                                            <div class="text-muted text-uppercase fw-semibold">Duplicates</div>
                                            <div class="fw-bold" id="import-progress-duplicates">-</div>
                                        </div>
                                        <div class="col">
                                            <div class="text-muted text-uppercase fw-semibold">Failed</div>
                                            <div class="fw-bold" id="import-progress-failed">-</div>
                                        </div>
                                    </div>
                                    <div class="mt-3 pt-3 border-top">
                                        <div class="text-muted text-uppercase fw-semibold small mb-2">Timeline</div>
                                        <dl class="row mb-0 small">
                                            <dt class="col-5">Started</dt>
                                            <dd class="col-7 mb-1" id="import-progress-started-at">Not recorded</dd>
                                            <dt class="col-5">Finished</dt>
                                            <dd class="col-7 mb-1" id="import-progress-finished-at">Not recorded</dd>
                                            <dt class="col-5">Failed</dt>
                                            <dd class="col-7 mb-0" id="import-progress-failed-at">Not recorded</dd>
                                        </dl>
                                    </div>
                                </div>
                            </form>
                            <div id="import-feedback" class="mt-4"></div>
                            <div class="mt-4 small text-muted">
                                <p class="fw-semibold mb-1">Tips</p>
                                <ul class="ps-3 mb-0">
                                    <li>Duplicate order IDs are skipped automatically.</li>
                                    <li>Validation errors are reported with examples to help fix the CSV.</li>
                                    <li>Refresh the table after a successful import to see the new rows.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card page-card">
                        <div class="card-header d-flex flex-column flex-md-row align-items-md-center gap-3">
                            <div>
                                <h2 class="h5 mb-1">Orders</h2>
                                <p class="text-muted mb-0">Powerful filtering, searching, and sorting courtesy of DataTables.</p>
                            </div>
                            <div class="ms-md-auto">
                                <button class="btn btn-outline-primary" id="refresh-table" type="button">Refresh Table</button>
                            </div>
                        </div>
                        <div class="card-body">
                            <form id="filters-form" class="filters-grid mb-4">
                                <div>
                                    <label for="filter-order-id" class="form-label fw-semibold">Order #</label>
                                    <input type="text" id="filter-order-id" class="form-control" placeholder="e.g. 731057">
                                </div>
                                <div>
                                    <label for="filter-region" class="form-label fw-semibold">Region</label>
                                    <input type="text" id="filter-region" class="form-control" placeholder="e.g. Sub-Saharan Africa">
                                </div>
                                <div>
                                    <label for="filter-country" class="form-label fw-semibold">Country</label>
                                    <input type="text" id="filter-country" class="form-control" placeholder="e.g. Kenya">
                                </div>
                                <div class="d-flex gap-2 flex-column flex-md-row">
                                    <button class="btn btn-primary flex-fill" type="submit">Apply Filters</button>
                                    <button class="btn btn-outline-secondary flex-fill" type="button" id="reset-filters">Reset</button>
                                </div>
                            </form>
                            <div class="datatable-container">
                                <div class="table-responsive">
                                    <table class="table table-striped align-middle w-100" id="orders-table">
                                        <thead>
                                            <tr>
                                                <th>Order #</th>
                                                <th>Region</th>
                                                <th>Country</th>
                                                <th>Item Type</th>
                                                <th>Sales Channel</th>
                                                <th>Priority</th>
                                                <th>Order Date</th>
                                                <th>Ship Date</th>
                                                <th>Units Sold</th>
                                                <th>Unit Price</th>
                                                <th>Total Revenue</th>
                                                <th>Total Profit</th>
                                            </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script src="{{ asset('js/jquery-3.7.1.min.js') }}"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>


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
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const latestImportEndpoint = @js(route('orders.import.latest'));
        const statusBaseUrl = @js(url('/orders/imports'));

        const filtersForm = document.getElementById('filters-form');
        const resetFiltersButton = document.getElementById('reset-filters');
        const refreshTableButton = document.getElementById('refresh-table');
        const importForm = document.getElementById('import-form');
        const importFeedback = document.getElementById('import-feedback');
        const importSpinner = document.getElementById('import-spinner');
        const importSubmit = document.getElementById('import-submit');
        const uploadProgressWrapper = document.getElementById('upload-progress-wrapper');
        const uploadProgressBar = document.getElementById('upload-progress-bar');
        const uploadProgressLabel = document.getElementById('upload-progress-label');
        const uploadProgressValue = document.getElementById('upload-progress-value');
        const importProgressCard = document.getElementById('import-progress-card');
        const importProgressTitle = document.getElementById('import-progress-title');
        const importProgressSubtitle = document.getElementById('import-progress-subtitle');
        const importProgressStatus = document.getElementById('import-progress-status');
        const importProgressBar = document.getElementById('import-progress-bar');
        const importProgressMetrics = {
            total: document.getElementById('import-progress-total'),
            processed: document.getElementById('import-progress-processed'),
            pending: document.getElementById('import-progress-pending'),
            inserted: document.getElementById('import-progress-inserted'),
            duplicates: document.getElementById('import-progress-duplicates'),
            failed: document.getElementById('import-progress-failed'),
        };
        const importProgressTimeline = {
            started: document.getElementById('import-progress-started-at'),
            finished: document.getElementById('import-progress-finished-at'),
            failed: document.getElementById('import-progress-failed-at'),
        };
        const REPORT_SAMPLE_LIMIT = 8;

        let importStatusUrl = null;
        let importStatusInterval = null;
        let activeImportId = null;
        let latestImportWatcher = null;
        let latestImportWatcherStartedAt = 0;

        const table = $('#orders-table').DataTable({
            processing: true,
            serverSide: true,
            stateSave: true,
            ajax: {
                url: '{{ route('orders.data') }}',
                data: function (params) {
                    params.order_id = document.getElementById('filter-order-id').value;
                    params.region = document.getElementById('filter-region').value;
                    params.country = document.getElementById('filter-country').value;
                },
            },
            order: [[6, 'desc']],
            lengthMenu: [
                [10, 25, 50, 100, -1],
                [10, 25, 50, 100, 'All'],
            ],
            columns: [
                { data: 'order_id', name: 'order_id' },
                { data: 'region', name: 'region' },
                { data: 'country', name: 'country' },
                { data: 'item_type', name: 'item_type' },
                { data: 'sales_channel', name: 'sales_channel' },
                { data: 'order_priority', name: 'order_priority' },
                {
                    data: 'order_date',
                    name: 'order_date',
                    render: function (data) {
                        return data ?? 'N/A';
                    },
                },
                {
                    data: 'ship_date',
                    name: 'ship_date',
                    render: function (data) {
                        return data ?? 'N/A';
                    },
                },
                { data: 'units_sold', name: 'units_sold', render: $.fn.dataTable.render.number(',', '.', 0) },
                {
                    data: 'unit_price',
                    name: 'unit_price',
                    render: $.fn.dataTable.render.number(',', '.', 2, '$'),
                },
                {
                    data: 'total_revenue',
                    name: 'total_revenue',
                    render: $.fn.dataTable.render.number(',', '.', 2, '$'),
                },
                {
                    data: 'total_profit',
                    name: 'total_profit',
                    render: $.fn.dataTable.render.number(',', '.', 2, '$'),
                },
            ],
        });

        filtersForm.addEventListener('submit', (event) => {
            event.preventDefault();
            table.ajax.reload();
        });

        resetFiltersButton.addEventListener('click', () => {
            document.getElementById('filter-order-id').value = '';
            document.getElementById('filter-region').value = '';
            document.getElementById('filter-country').value = '';
            table.ajax.reload();
        });

        refreshTableButton.addEventListener('click', () => table.ajax.reload());

        importForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            await handleImport();
        });

        resumeLatestImport();

        async function handleImport() {
            const formData = new FormData(importForm);
            const importStartedAt = Date.now();
            setImportLoading(true);
            clearFeedback();
            resetUploadProgress();
            startLatestImportWatcher(importStartedAt);

            try {
                const payload = await sendImportRequest(formData);
                importForm.reset();

                const summaryHtml = buildSummaryHtml(payload?.summary, payload?.report, {
                    importId: payload?.import_id ?? null,
                    timestamps: payload?.timestamps ?? null,
                });
                const helperMessage = payload?.message
                    ? `<p class="mb-2">${escapeHtml(payload.message)}</p>`
                    : '';

                showFeedback('success', `${helperMessage}${summaryHtml}`);
                table.ajax.reload(null, false);
                startImportMonitor(payload.status_url, payload);
            } catch (error) {
                const message = formatErrorMessage(error?.payload);
                showFeedback('danger', message);
                console.error(error);
            } finally {
                stopLatestImportWatcher();
                setImportLoading(false);
            }
        }

        function sendImportRequest(formData) {
            return new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();

                xhr.open('POST', importForm.action, true);
                xhr.responseType = 'json';
                xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

                xhr.upload.addEventListener('loadstart', () => {
                    showUploadProgress();
                    setUploadProgressActiveState(true);
                    setUploadProgressPercent(0);
                    setUploadProgressLabel('Uploading file...');
                });

                xhr.upload.addEventListener('progress', (event) => {
                    if (!event.lengthComputable) {
                        setUploadProgressLabel('Uploading file...');
                        return;
                    }

                    const percent = Math.max(0, Math.min(100, Math.round((event.loaded / event.total) * 100)));
                    setUploadProgressPercent(percent);
                    setUploadProgressLabel(percent >= 100 ? 'Finalizing upload...' : 'Uploading file...');
                });

                xhr.upload.addEventListener('load', () => {
                    setUploadProgressPercent(100);
                    setUploadProgressLabel('Upload complete. Processing import...');
                });

                xhr.addEventListener('load', () => {
                    const payload = xhr.response ?? safeJsonParse(xhr.responseText);

                    if (xhr.status >= 200 && xhr.status < 300) {
                        markUploadFinished();
                        resolve(payload ?? {});
                        return;
                    }

                    markUploadFailed();
                    reject({ type: 'server', payload, status: xhr.status });
                });

                xhr.addEventListener('error', () => {
                    markUploadFailed();
                    reject({ type: 'network' });
                });

                xhr.send(formData);
            });
        }

        function resetUploadProgress() {
            setUploadProgressPercent(0);
            setUploadProgressLabel('Preparing upload...');
            uploadProgressWrapper.classList.add('d-none');
            uploadProgressBar.classList.remove('bg-success', 'bg-danger');
            setUploadProgressActiveState(true);
        }

        function showUploadProgress() {
            uploadProgressWrapper.classList.remove('d-none');
        }

        function setUploadProgressPercent(percent) {
            const bounded = Math.max(0, Math.min(100, Math.round(percent)));
            uploadProgressBar.style.width = `${bounded}%`;
            uploadProgressBar.textContent = `${bounded}%`;
            uploadProgressBar.setAttribute('aria-valuenow', String(bounded));
            uploadProgressValue.textContent = `${bounded}%`;
        }

        function setUploadProgressLabel(text) {
            uploadProgressLabel.textContent = text;
        }

        function setUploadProgressActiveState(isActive) {
            uploadProgressBar.classList.toggle('progress-bar-striped', isActive);
            uploadProgressBar.classList.toggle('progress-bar-animated', isActive);
        }

        function markUploadFinished() {
            showUploadProgress();
            setUploadProgressPercent(100);
            setUploadProgressLabel('Import finished.');
            setUploadProgressActiveState(false);
            uploadProgressBar.classList.remove('bg-danger');
            uploadProgressBar.classList.add('bg-success');
        }

        function markUploadFailed() {
            showUploadProgress();
            setUploadProgressActiveState(false);
            uploadProgressBar.classList.remove('bg-success');
            uploadProgressBar.classList.add('bg-danger');
            setUploadProgressLabel('Upload failed. Please try again.');
        }

        function clearFeedback() {
            importFeedback.innerHTML = '';
        }

        function showFeedback(type, message) {
            importFeedback.innerHTML = `<div class="alert alert-${type}" role="alert">${message}</div>`;
        }

        function setImportLoading(state) {
            importSubmit.disabled = state;
            importSpinner.classList.toggle('d-none', !state);
        }

        function buildSummaryHtml(summary = {}, report = null, context = {}) {
            const summaryData = summary ?? {};
            const total = Number(summaryData.total_rows ?? 0);
            const processed = Number(summaryData.processed_rows ?? total);
            const inserted = Number(summaryData.inserted_rows ?? 0);
            const duplicates = Number(summaryData.duplicate_rows ?? 0);
            const failed = Number(summaryData.failed_rows ?? 0);
            const normalizedContext = {
                importId: context.importId ?? null,
                duplicatesUrl: context.duplicatesUrl ?? buildDuplicateReportUrl(context.importId ?? null),
                timestamps: context.timestamps ?? null,
            };

            const summaryHtml = `
                <div class="mb-2">
                    <strong>Import completed.</strong>
                </div>
                <ul class="mb-0">
                    <li><strong>Total rows:</strong> ${escapeHtml(total.toLocaleString())}</li>
                    <li><strong>Processed:</strong> ${escapeHtml(processed.toLocaleString())}</li>
                    <li><strong>Inserted:</strong> ${escapeHtml(inserted.toLocaleString())}</li>
                    <li><strong>Duplicates:</strong> ${escapeHtml(duplicates.toLocaleString())}</li>
                    <li><strong>Failed:</strong> ${escapeHtml(failed.toLocaleString())}</li>
                </ul>
            `;

            const timelineHtml = buildTimelineHtml(normalizedContext.timestamps);

            return `${summaryHtml}${timelineHtml}${buildReportHtml(report, normalizedContext)}`;
        }

        function buildReportHtml(report, context = {}) {
            if (!report) {
                return '';
            }

            const available = report.available !== false;
            const duplicates = Array.isArray(report.duplicates) ? report.duplicates : [];
            const failed = Array.isArray(report.failed) ? report.failed : [];

            if (!available) {
                return report.message
                    ? `<p class="mt-3 mb-0 text-muted">${escapeHtml(report.message)}</p>`
                    : '';
            }

            const sections = [];

            if (duplicates.length > 0) {
                sections.push(renderDuplicateSection(duplicates, context));
            }

            if (failed.length > 0) {
                sections.push(renderFailureSection(failed));
            }

            if (!sections.length) {
                return '<p class="mt-3 mb-0 text-muted">No duplicates or validation errors detected.</p>';
            }

            return `
                <div class="mt-3">
                    <p class="fw-semibold mb-2">Detailed report</p>
                    ${sections.join('')}
                </div>
            `;
        }

        function buildTimelineHtml(timestamps) {
            const snapshot = timestamps ?? {};
            const entries = [
                { label: 'Started', value: snapshot.started_at ?? snapshot.started ?? null, fallback: 'Not recorded' },
                { label: 'Finished', value: snapshot.finished_at ?? snapshot.finished ?? null, fallback: 'Not recorded' },
                { label: 'Failed', value: snapshot.failed_at ?? snapshot.failed ?? null, fallback: 'No failures recorded' },
            ];

            const hasTimestamps = entries.some((entry) => Boolean(entry.value));

            if (!hasTimestamps) {
                return '';
            }

            const items = entries
                .map((entry) => {
                    const formatted = entry.value ? formatTimestamp(entry.value) : null;
                    const text = formatted ?? entry.fallback;

                    return `<li><strong>${escapeHtml(entry.label)}:</strong> ${escapeHtml(text)}</li>`;
                })
                .join('');

            return `
                <div class="mt-3">
                    <p class="fw-semibold mb-2">Timeline</p>
                    <ul class="mb-0">
                        ${items}
                    </ul>
                </div>
            `;
        }

        function renderDuplicateSection(samples, context = {}) {
            const limited = samples.slice(0, REPORT_SAMPLE_LIMIT);
            const rows = limited
                .map((sample) => {
                    const orderId = sample?.order_id ?? sample?.row?.['Order ID'] ?? 'N/A';
                    const reason = sample?.reason ?? 'Duplicate order ID';

                    return `
                        <tr>
                            <td>${escapeHtml(String(orderId))}</td>
                            <td>${escapeHtml(reason)}</td>
                            <td>${formatRowPreview(sample?.row)}</td>
                        </tr>
                    `;
                })
                .join('');

            const note = samples.length > limited.length
                ? `<div class="text-muted small mt-2">Showing ${limited.length} of ${samples.length} duplicate samples.</div>`
                : '';
            const duplicatesUrl = context.duplicatesUrl ? escapeHtml(context.duplicatesUrl) : null;
            const viewAllButton = duplicatesUrl
                ? `
                    <div class="mt-3">
                        <a
                            class="btn btn-outline-primary btn-sm"
                            href="${duplicatesUrl}"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Open full duplicate report
                        </a>
                    </div>
                `
                : '';

            return `
                <div class="border rounded-3 p-3 mb-3">
                    <h4 class="h6 mb-3">Duplicate entries</h4>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Order ID</th>
                                    <th scope="col">Reason</th>
                                    <th scope="col">Row snapshot</th>
                                </tr>
                            </thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>
                    ${note}
                    ${viewAllButton}
                </div>
            `;
        }

        function renderFailureSection(samples) {
            const limited = samples.slice(0, REPORT_SAMPLE_LIMIT);
            const rows = limited
                .map((sample) => {
                    const reason = sample?.reason ?? 'Validation failed';

                    return `
                        <tr>
                            <td>${escapeHtml(reason)}</td>
                            <td>${formatRowPreview(sample?.row)}</td>
                        </tr>
                    `;
                })
                .join('');

            const note = samples.length > limited.length
                ? `<div class="text-muted small mt-2">Showing ${limited.length} of ${samples.length} failure samples.</div>`
                : '';

            return `
                <div class="border rounded-3 p-3">
                    <h4 class="h6 mb-3">Validation failures</h4>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Reason</th>
                                    <th scope="col">Row snapshot</th>
                                </tr>
                            </thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>
                    ${note}
                </div>
            `;
        }

        function formatRowPreview(row) {
            if (!row || typeof row !== 'object') {
                return '<span class="text-muted">Unavailable</span>';
            }

            const entries = Object.entries(row);
            const preview = entries
                .slice(0, 5)
                .map(([key, value]) => `${key}: ${value ?? 'N/A'}`)
                .map((entry) => escapeHtml(entry))
                .join(', ');

            const suffix = entries.length > 5 ? '…' : '';

            return `<code class="small d-block text-break">${preview}${suffix}</code>`;
        }

        function formatTimestamp(value) {
            if (!value) {
                return null;
            }

            const date = new Date(value);

            if (Number.isNaN(date.getTime())) {
                return null;
            }

            return date.toLocaleString();
        }

        function setTimelineValue(target, value, fallback = 'Not recorded') {
            if (!target) {
                return;
            }

            const formatted = formatTimestamp(value);
            target.textContent = formatted ?? fallback;
        }

        function safeJsonParse(text) {
            if (!text) {
                return null;
            }

            try {
                return JSON.parse(text);
            } catch (_) {
                return null;
            }
        }

        function formatErrorMessage(payload) {
            if (payload && typeof payload === 'object') {
                if (payload.errors && typeof payload.errors === 'object') {
                    return Object.values(payload.errors)
                        .flat()
                        .map(escapeHtml)
                        .join('<br>');
                }

                if (payload.message) {
                    return escapeHtml(payload.message);
                }
            }

            if (typeof payload === 'string' && payload.trim().length > 0) {
                return escapeHtml(payload);
            }

            return 'Unable to import the file. Please check the CSV and try again.';
        }


        function startImportMonitor(statusUrl, bootstrap = {}) {
            const resolvedUrl = statusUrl ?? buildStatusUrl(bootstrap.import_id ?? bootstrap.id);

            if (!resolvedUrl) {
                return;
            }

            stopLatestImportWatcher();

            const bootstrapId = bootstrap.id ?? bootstrap.import_id ?? extractImportIdFromStatusUrl(resolvedUrl);
            const isSameImport = bootstrapId && activeImportId && bootstrapId === activeImportId;

            importStatusUrl = resolvedUrl;
            activeImportId = bootstrapId ?? activeImportId;

            if (bootstrap && Object.keys(bootstrap).length > 0) {
                const summary = bootstrap.summary ?? {};
                const timestamps = bootstrap.timestamps ?? {};
                const parseNumber = (value, fallback = null) => {
                    const parsed = Number(value);
                    return Number.isFinite(parsed) ? parsed : fallback;
                };

                const totalRows = parseNumber(summary.total_rows ?? bootstrap.total_rows, null);
                const processedRows = parseNumber(summary.processed_rows ?? bootstrap.processed_rows, 0);
                const insertedRows = parseNumber(summary.inserted_rows ?? bootstrap.inserted_rows, 0);
                const duplicateRows = parseNumber(summary.duplicate_rows ?? bootstrap.duplicate_rows, 0);
                const failedRows = parseNumber(summary.failed_rows ?? bootstrap.failed_rows, 0);
                const percentage = totalRows && totalRows > 0
                    ? Math.min(1, processedRows / totalRows)
                    : (typeof bootstrap.percentage === 'number' ? bootstrap.percentage : 0);

                renderProgress({
                    id: bootstrapId,
                    original_name: bootstrap.original_name ?? null,
                    status: bootstrap.status ?? 'pending',
                    total_rows: totalRows,
                    processed_rows: processedRows,
                    inserted_rows: insertedRows,
                    duplicate_rows: duplicateRows,
                    failed_rows: failedRows,
                    percentage,
                    started_at: timestamps.started_at ?? bootstrap.started_at ?? null,
                    finished_at: timestamps.finished_at ?? bootstrap.finished_at ?? null,
                    failed_at: timestamps.failed_at ?? bootstrap.failed_at ?? null,
                    is_terminal: bootstrap.is_terminal ?? false,
                });
            }

            fetchImportStatus();

            if (!importStatusInterval || !isSameImport) {
                if (importStatusInterval) {
                    clearInterval(importStatusInterval);
                }
                importStatusInterval = setInterval(fetchImportStatus, 2000);
            }
        }

        function stopImportMonitor() {
            if (importStatusInterval) {
                clearInterval(importStatusInterval);
                importStatusInterval = null;
            }

            importStatusUrl = null;
        }

        async function fetchImportStatus() {
            if (!importStatusUrl) {
                return;
            }

            try {
                const response = await fetch(importStatusUrl, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        Accept: 'application/json',
                    },
                });

                if (!response.ok) {
                    throw new Error('Unable to load import status');
                }

                const status = await response.json();
                renderProgress(status);

                if (status.is_terminal) {
                    stopImportMonitor();
                    handleTerminalStatus(status);
                }
            } catch (error) {
                console.error(error);
            }
        }

        function handleTerminalStatus(status, options = {}) {
            if (!status) {
                return;
            }

            const { reloadTable = true } = options;
            const isCompleted = status.status === 'completed';

            if (isCompleted) {
                showFeedback('success', buildSummaryHtml(status, status?.report, {
                    importId: status.id ?? null,
                    timestamps: {
                        started_at: status.started_at ?? null,
                        finished_at: status.finished_at ?? null,
                        failed_at: status.failed_at ?? null,
                    },
                }));

                if (reloadTable) {
                    table.ajax.reload();
                }
            } else {
                const reason = status.message
                    ? escapeHtml(status.message)
                    : 'Import failed. Please review the CSV and try again.';
                showFeedback('danger', reason);
            }
        }

        function renderProgress(status) {
            if (!status) {
                importProgressCard.classList.add('d-none');
                return;
            }

            importProgressCard.classList.remove('d-none');
            activeImportId = status.id ?? activeImportId;

            importProgressTitle.textContent = status.original_name ?? 'Current import';

            const chunkSubtitle = status.total_chunks
                ? `Chunks ${status.completed_chunks ?? 0} / ${status.total_chunks}`
                : 'Preparing workload...';

            const badgeClassMap = {
                failed: 'bg-danger',
                completed: 'bg-success',
                processing: 'bg-primary',
                preparing: 'bg-info',
                pending: 'bg-secondary',
            };

            const badgeClass = badgeClassMap[status.status] ?? 'bg-secondary';
            importProgressStatus.className = `badge ${badgeClass}`;
            importProgressStatus.textContent = (status.status ?? 'pending')
                .toString()
                .replace(/^\w/, (char) => char.toUpperCase());

            const totalRows = status.total_rows ?? 0;
            const processedRows = status.processed_rows ?? 0;
            const pendingRows = totalRows ? Math.max(totalRows - processedRows, 0) : null;

            if (totalRows) {
                const pendingLabel = `${pendingRows.toLocaleString()} pending`;
                importProgressSubtitle.textContent = status.total_chunks
                    ? `${pendingLabel} • ${chunkSubtitle}`
                    : pendingLabel;
            } else {
                importProgressSubtitle.textContent = chunkSubtitle;
            }

            importProgressMetrics.total.textContent = totalRows ? totalRows.toLocaleString() : 'Calculating...';
            importProgressMetrics.processed.textContent = processedRows.toLocaleString();
            importProgressMetrics.pending.textContent = pendingRows === null
                ? 'Calculating...'
                : pendingRows.toLocaleString();
            importProgressMetrics.inserted.textContent = (status.inserted_rows ?? 0).toLocaleString();
            importProgressMetrics.duplicates.textContent = (status.duplicate_rows ?? 0).toLocaleString();
            importProgressMetrics.failed.textContent = (status.failed_rows ?? 0).toLocaleString();

            setTimelineValue(importProgressTimeline.started, status.started_at, 'Not started yet');
            setTimelineValue(importProgressTimeline.finished, status.finished_at, 'Not finished yet');
            setTimelineValue(importProgressTimeline.failed, status.failed_at, 'No failures recorded');

            const percent = Math.min(100, Math.max(0, Math.round(((status.percentage ?? 0) * 100))));

            if (!totalRows || status.status === 'preparing') {
                importProgressBar.classList.add('progress-bar-striped', 'progress-bar-animated');
                importProgressBar.style.width = '100%';
                importProgressBar.textContent = 'Preparing...';
            } else {
                importProgressBar.classList.remove('progress-bar-striped', 'progress-bar-animated');
                importProgressBar.style.width = `${percent}%`;
                importProgressBar.textContent = `${percent}%`;
            }

            updateUploadProcessingLabel(status);
        }

        async function resumeLatestImport() {
            try {
                const status = await loadLatestImportStatus();

                if (!status) {
                    clearImportProgressCard();
                    stopImportMonitor();
                    return;
                }

                if (status.is_terminal) {
                    renderProgress(status);
                    handleTerminalStatus(status, { reloadTable: false });
                    return;
                }

                startImportMonitor(buildStatusUrl(status.id), status);
            } catch (error) {
                console.error(error);
            }
        }

        function startLatestImportWatcher(startedAt) {
            stopLatestImportWatcher();
            latestImportWatcherStartedAt = startedAt ?? Date.now();

            const attemptBootstrap = async () => {
                try {
                    const status = await loadLatestImportStatus();

                    if (!status || !status.id) {
                        return;
                    }

                    if (status.id === activeImportId) {
                        return;
                    }

                    const startedAtMs = Date.parse(status.started_at ?? '');

                    if (!Number.isFinite(startedAtMs)) {
                        return;
                    }

                    if (startedAtMs + 5000 < latestImportWatcherStartedAt) {
                        return;
                    }

                    stopLatestImportWatcher();
                    startImportMonitor(buildStatusUrl(status.id), status);
                } catch (error) {
                    console.error(error);
                }
            };

            latestImportWatcher = setInterval(attemptBootstrap, 2000);
            attemptBootstrap();
        }

        function stopLatestImportWatcher() {
            if (latestImportWatcher) {
                clearInterval(latestImportWatcher);
                latestImportWatcher = null;
            }

            latestImportWatcherStartedAt = 0;
        }

        function clearImportProgressCard() {
            importProgressCard.classList.add('d-none');
            activeImportId = null;
            importProgressStatus.className = 'badge bg-secondary';
            importProgressStatus.textContent = 'Pending';
            importProgressSubtitle.textContent = 'Waiting for upload...';
            Object.values(importProgressMetrics).forEach((node) => {
                if (node) {
                    node.textContent = '-';
                }
            });
            Object.values(importProgressTimeline).forEach((node) => {
                if (node) {
                    node.textContent = 'Not recorded';
                }
            });
            importProgressBar.classList.add('progress-bar-striped', 'progress-bar-animated');
            importProgressBar.style.width = '100%';
            importProgressBar.textContent = 'Waiting...';
        }

        async function loadLatestImportStatus() {
            const response = await fetch(latestImportEndpoint, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
            });

            if (response.status === 204) {
                return null;
            }

            if (!response.ok) {
                throw new Error('Unable to load latest import status');
            }

            return response.json();
        }

        function updateUploadProcessingLabel(status) {
            if (!status || !uploadProgressLabel) {
                return;
            }

            const isTerminal = status.is_terminal
                ?? (status.status === 'completed' || status.status === 'failed');

            if (isTerminal || uploadProgressWrapper.classList.contains('d-none')) {
                return;
            }

            const total = Number(status.total_rows ?? 0);

            if (!Number.isFinite(total) || total <= 0) {
                return;
            }

            const processed = Math.max(0, Number(status.processed_rows ?? 0));
            const pending = Math.max(0, total - processed);

            setUploadProgressLabel(
                `Processing import\u2026 ${processed.toLocaleString()} of ${total.toLocaleString()} rows processed (${pending.toLocaleString()} pending)`
            );
        }

        function extractImportIdFromStatusUrl(url) {
            if (!url || typeof url !== 'string') {
                return null;
            }

            const segments = url.replace(/\/+$/, '').split('/');
            return segments.length ? segments[segments.length - 1] : null;
        }

        function buildStatusUrl(id) {
            if (!id) {
                return null;
            }

            return `${statusBaseUrl}/${id}`;
        }

        function buildDuplicateReportUrl(id) {
            const statusUrl = buildStatusUrl(id);

            if (!statusUrl) {
                return null;
            }

            return `${statusUrl}/duplicates`;
        }
    });
</script>

    </body>
</html>
