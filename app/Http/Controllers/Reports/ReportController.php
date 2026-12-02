<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportExport;
use App\Models\AssetCategory;
use App\Models\AssetStatus;
use App\Models\AuditCampaign;
use App\Models\Company;
use App\Models\DisposalType;
use App\Models\Location;
use App\Models\ExportLog;
use App\Models\MaintenanceType;
use App\Models\MovementType;
use App\Models\User;
use App\Services\Reports\DepreciationRegisterBuilder;
use App\Services\Reports\ReportPdfExporter;
use App\Services\Reports\ReportRegistry;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    /** Exports at or below this row count stream immediately instead of being queued — mirrors Assets\ExportController. */
    private const INLINE_ROW_THRESHOLD = 500;

    /** Filters accepted per report type — whitelisted from the request, same shape ReportService expects. */
    private const FILTER_KEYS = [
        'asset_register'        => ['company_id', 'category_id', 'asset_type_id', 'status_id', 'location_id', 'department_id', 'branch_id', 'search', 'include_external'],
        'movement'               => ['company_id', 'movement_type_id', 'status', 'receipt_status', 'date_from', 'date_to', 'search', 'location_id'],
        'intercompany_transfer'  => ['from_company_id', 'to_company_id', 'date_from', 'date_to', 'search', 'location_id'],
        'disposal'               => ['company_id', 'disposal_type_id', 'status', 'date_from', 'date_to', 'search', 'location_id'],
        'maintenance'            => ['company_id', 'maintenance_type_id', 'status', 'is_capitalized', 'date_from', 'date_to', 'search', 'location_id'],
        'amc_warranty'           => ['company_id', 'kind', 'expiry_status', 'date_from', 'date_to', 'search', 'location_id'],
        'aging'                  => ['company_id', 'category_id', 'status_id', 'include_external', 'location_id'],
        'utilization'            => ['company_id', 'include_external', 'location_id'],
        'audit_compliance'       => ['company_id', 'status', 'changed_by', 'date_from', 'date_to', 'location_id'],
        'audit_campaign'          => ['campaign_id', 'company_id', 'status', 'search', 'date_from', 'date_to', 'location_id'],
        'depreciation_schedule'  => ['company_id', 'category_id', 'department_id', 'status', 'search', 'location_id'],
        'depreciation_register'  => ['fy', 'company_id', 'category_id', 'location_id'],
    ];

    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportPdfExporter $pdfExporter,
    ) {
    }

    public function index(): View
    {
        $this->authorize('reports.view');

        return view('modules.reports.index', ['reportTypes' => ReportRegistry::all()]);
    }

    public function show(Request $request, string $type): View
    {
        $this->authorize('reports.view');
        ReportRegistry::assertEnabled($type);

        $filters = $request->only(self::FILTER_KEYS[$type] ?? []);
        $filters = array_filter($filters, fn ($v) => $v !== null && $v !== '');

        $rows = match ($type) {
            'utilization'           => $this->reports->buildUtilizationRows($filters),
            // A register is read whole (class subtotals + grand total), never paginated.
            'depreciation_register' => app(DepreciationRegisterBuilder::class)->rows($filters),
            default                 => $this->reports->queryFor($type, $filters)->paginate(20)->withQueryString(),
        };

        return view("modules.reports.show", [
            'type'    => $type,
            'label'   => ReportRegistry::label($type),
            'rows'    => $rows,
            'filters' => $filters,
        ] + $this->lookups());
    }

    // Symfony Response: inline PDF returns Illuminate\Http\Response, Excel a BinaryFileResponse,
    // the queued path a redirect. (The old RedirectResponse|BinaryFileResponse union made every
    // inline "Export PDF" a 500.)
    public function export(Request $request, string $type): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorize('reports.export');
        ReportRegistry::assertEnabled($type);

        $format = $request->input('format') === 'pdf' ? 'pdf' : 'xlsx';
        $filters = $request->only(self::FILTER_KEYS[$type] ?? []);
        $filters = array_filter($filters, fn ($v) => $v !== null && $v !== '');

        $export = $this->reports->exportFor($type, $filters);
        $count = $export->rowCount();

        if ($count <= self::INLINE_ROW_THRESHOLD) {
            $fileName = "{$type}-report-".now()->format('Ymd-His').".{$format}";
            ExportLog::record($type, $filters, $count, $fileName);

            return $format === 'pdf'
                ? $this->pdfExporter->render($this->pdfTitle($type, $filters), $export)->download($fileName)
                : Excel::download($export, $fileName);
        }

        GenerateReportExport::dispatch($request->user()->id, $type, $filters, $format);

        return redirect()->route('reports.show', $type)
            ->with('success', "Export queued for {$count} rows — you'll be notified when it's ready.");
    }

    private function pdfTitle(string $type, array $filters): string
    {
        return $type === 'depreciation_register'
            ? app(DepreciationRegisterBuilder::class)->title($filters)
            : ReportRegistry::label($type);
    }

    private function lookups(): array
    {
        return [
            'companies'     => Company::visible()->orderBy('name')->get(),
            'categories'    => AssetCategory::orderBy('name')->get(),
            'locations'     => Location::visible()->orderBy('name')->get(),
            'statuses'      => AssetStatus::orderBy('name')->get(),
            'movementTypes' => MovementType::where('is_active', true)->orderBy('name')->get(),
            'disposalTypes' => DisposalType::where('is_active', true)->orderBy('name')->get(),
            'maintenanceTypes' => MaintenanceType::where('is_active', true)->orderBy('name')->get(),
            'users'         => User::where('is_active', true)->orderBy('name')->get(),
            'auditCampaigns' => AuditCampaign::orderBy('name')->get(),
        ];
    }
}
