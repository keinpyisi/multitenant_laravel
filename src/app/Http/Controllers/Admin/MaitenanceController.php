<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DISK;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Maintenance_Validation;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Class MaitenanceController
 *
 * Handles the display and saving of maintenance mode settings.
 */
class MaitenanceController extends Controller
{
    /**
     * HTTP request instance
     */
    private Request $request;

    /**
     * Constructor to initialize request object
     */
    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /**
     * Show the maintenance settings page.
     *
     * Reads maintenance settings from the JSON file stored in the backend disk
     * and passes the decoded contents to the view.
     *
     * @return View
     */
    public function index()
    {
        $header_js_defines = ['resources/js/admins/maitenance/index.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];

        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);
        $settingPath = 'admins/files/_settings/';
        $jsonFileName = 'maintenance.json';
        $fullJsonPath = $settingPath.$jsonFileName;

        // Check if the maintenance.json file exists and read its contents
        $json_data = [];
        if (Storage::disk(DISK::BACKEND->value)->exists($fullJsonPath)) {
            try {
                $existingJsonContent = Storage::disk(DISK::BACKEND->value)->get($fullJsonPath);
                $json_data = json_decode($existingJsonContent, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    log_message('Error decoding existing JSON: '.json_last_error_msg());
                    $json_data = [];
                } else {
                    log_message('Existing maintenance settings loaded successfully');
                }
            } catch (Exception $e) {
                log_message('Error reading existing maintenance settings: '.$e->getMessage());
            }
        }

        // Return the view with the paginated tenants
        return view('admin.pages.admins.maintenance.index', compact('json_data'));
    }

    /**
     * Store maintenance settings to JSON file.
     *
     * Parses the input request, validates date ranges and IPs, and saves
     * the settings as JSON into a backend file.
     *
     * @return RedirectResponse
     *
     * @throws \Throwable
     */
    public function store(Maintenance_Validation $request)
    {
        try {
            // 1) 入力の正規化
            $data = $request->all();

            // mode: maintenance を優先、なければ maintenance_0
            $mode = strtolower($data['maintenance'] ?? ($data['maintenance_0'] ?? 'off'));
            if (! in_array($mode, ['on', 'off', 'scheduled'], true)) {
                $mode = 'off';
            }

            // 2) term の解釈（scheduled のときだけ必須）
            $startDate = null;
            $endDate = null;

            $termStr = $data['maintenance_term'] ?? null; // flatpickr の range（"start to end"）や null

            if ($mode === 'scheduled') {
                if (is_string($termStr) && trim($termStr) !== '') {
                    // " to " で分割（前後空白許容）
                    $termParts = preg_split('/\s+to\s+/i', trim($termStr), 2);
                    if (! $termParts || count($termParts) !== 2) {
                        return back()
                            ->withErrors([
                                'maintenance_term' => 'Invalid maintenance term format',
                            ])
                            ->withInput();
                    }

                    try {
                        $startDate = Carbon::parse($termParts[0]);
                        $endDate = Carbon::parse($termParts[1]);

                        if ($startDate >= $endDate) {
                            return back()
                                ->withErrors([
                                    'maintenance_term' => 'End date must be after start date',
                                ])
                                ->withInput();
                        }
                    } catch (\Throwable $ex) {
                        return redirect()
                            ->route('admin.maitenance.index')
                            ->with('error', [
                                'title' => __('lang.error_title'),
                                'text' => __('lang.error', ['attribute' => $ex->getMessage()]),
                            ]);
                    }
                } else {
                    // scheduled だが期間が無い → バリデーションエラー
                    return back()
                        ->withErrors([
                            'maintenance_term' => 'Maintenance term is required for scheduled mode',
                        ])
                        ->withInput();
                }
            }

            // 3) allow_ip 正規化（文字列→配列 / 配列→トリム / 空は []）
            $ipRaw = $data['allow_ip'] ?? '';
            if (is_array($ipRaw)) {
                $ipAddresses = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $ipRaw), fn ($v) => $v !== ''));
            } else {
                $ipAddresses = array_values(
                    array_filter(preg_split('/\r\n|\r|\n/', (string) $ipRaw) ?: [], fn ($v) => trim($v) !== ''),
                );
            }

            // 4) 保存用データ組み立て
            $maintenanceData = [
                // mode はそのまま残す（過去互換のため maintenance_0 も一緒に出力したい場合はここで付与）
                'maintenance' => $mode,
                'allow_ip' => $ipAddresses,
            ];

            // scheduled のときだけ期間を持たせる（null は保存しない）
            if ($mode === 'scheduled' && $startDate && $endDate) {
                $maintenanceData['maintenance_term'] = [
                    // 既存スキーマの綴りに合わせる（maintanance_*）
                    'maintanance_term_start' => $startDate->format('Y-m-d H:i:s'),
                    'maintanance_term_end' => $endDate->format('Y-m-d H:i:s'),
                ];
            } else {
                // 念のため既存キーが来ていても削除
                unset($data['maintenance_term']);
            }

            // 5) マージして JSON 保存
            $allData = array_merge($data, $maintenanceData);

            $jsonData = json_encode($allData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $settingPath = 'admins/files/_settings/';
            $jsonFileName = 'maintenance.json';

            $ok = \Storage::disk(DISK::BACKEND->value)->put($settingPath.$jsonFileName, $jsonData);

            if (! $ok) {
                \Log::error('Error saving maintenance settings: Storage operation failed');

                return redirect()
                    ->route('admin.maitenance.index')
                    ->with('error', [
                        'title' => __('lang.error_title'),
                        'text' => 'Failed to save maintenance settings.',
                    ]);
            }

            return redirect()
                ->route('admin.maitenance.index')
                ->with('success', [
                    'title' => __('lang.success_title'),
                    'text' => __('lang.success', ['attribute' => 'メンテナンス']),
                ]);
        } catch (\Throwable $ex) {
            \Log::error('Maintenance store error: '.$ex->getMessage(), ['trace' => $ex->getTraceAsString()]);

            return redirect()
                ->route('admin.maitenance.index')
                ->with('error', [
                    'title' => __('lang.error_title'),
                    'text' => __('lang.error', ['attribute' => $ex->getMessage()]),
                ]);
        }
    }
}
