<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Webhook receiver untuk sinkronisasi otomatis pelanggan baru dari Auto-PSB (form-psb).
 *
 * Endpoint (via application/config/routes.php):
 * - GET  /api/psb/health
 * - POST /api/psb/customers
 *
 * Autentikasi:
 * - X-PSB-Tenant        : kode tenant yang cocok dengan psb_webhook_tenant_code
 * - X-PSB-Timestamp     : Unix timestamp detik (toleransi replay +/- 300 detik)
 * - X-PSB-Signature     : HMAC-SHA256(timestamp . "." . raw_body, psb_webhook_secret)
 */
class Psb_sync extends CI_Controller
{
    /** @var array<string, mixed> */
    private $webhookConfig = array();

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->model(array('odp_m'));
        $this->config->load('psb_webhook', TRUE, TRUE);

        $loaded = $this->config->item('psb_webhook');
        $this->webhookConfig = is_array($loaded) ? $loaded : array();
    }

    /**
     * GET /api/psb/health
     */
    public function health()
    {
        if (strtoupper((string) $this->input->method(TRUE)) !== 'GET') {
            $this->_json_response(405, array(
                'status' => false,
                'message' => 'Method tidak diizinkan. Gunakan GET.',
            ));
            return;
        }

        if (!$this->_authenticate('')) {
            return;
        }

        try {
            $this->db->query('SELECT 1');
        } catch (Throwable $e) {
            $this->_json_response(503, array(
                'status' => false,
                'message' => 'Koneksi database billing bermasalah.',
            ));
            return;
        }

        $hasExternalCol = $this->db->field_exists('external_psb_id', 'customer');
        if (!$hasExternalCol) {
            $this->_json_response(503, array(
                'status' => false,
                'tenant_code' => (string) $this->_cfg('psb_webhook_tenant_code', ''),
                'external_psb_id_column' => false,
                'message' => 'Kolom customer.external_psb_id belum dimigrasi pada database tenant ini.',
            ));
            return;
        }

        $routersCount = (int) $this->db->count_all('router');
        $activePackagesCount = (int) $this->db
            ->where('is_active', 1)
            ->from('package_item')
            ->count_all_results();

        $this->_json_response(200, array(
            'status' => true,
            'tenant_code' => (string) $this->_cfg('psb_webhook_tenant_code', ''),
            'db_ready' => true,
            'external_psb_id_column' => true,
            'routers' => $routersCount,
            'active_packages' => $activePackagesCount,
            'server_time' => time(),
        ));
    }

    /**
     * POST /api/psb/customers
     */
    public function customers()
    {
        if (strtoupper((string) $this->input->method(TRUE)) !== 'POST') {
            $this->_json_response(405, array(
                'status' => false,
                'message' => 'Method tidak diizinkan. Gunakan POST.',
            ));
            return;
        }

        $rawBody = (string) file_get_contents('php://input');
        if (!$this->_authenticate($rawBody)) {
            return;
        }

        if (!$this->db->field_exists('external_psb_id', 'customer')) {
            $this->_json_response(503, array(
                'status' => false,
                'message' => 'Kolom customer.external_psb_id belum dimigrasi.',
            ));
            return;
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            $this->_json_response(400, array(
                'status' => false,
                'message' => 'Payload JSON tidak valid.',
            ));
            return;
        }

        $externalPsbId = isset($payload['external_psb_id']) ? (int) $payload['external_psb_id'] : 0;
        if ($externalPsbId <= 0) {
            $this->_json_response(422, array(
                'status' => false,
                'message' => 'Field external_psb_id wajib berupa angka positif.',
            ));
            return;
        }

        // Fast idempotency check before lookups
        $existing = $this->db
            ->select('customer_id, no_services, name')
            ->get_where('customer', array('external_psb_id' => $externalPsbId))
            ->row_array();

        if (!empty($existing)) {
            $this->_json_response(200, array(
                'status' => true,
                'idempotent' => true,
                'no_services' => (string) $existing['no_services'],
                'customer_id' => (int) $existing['customer_id'],
                'message' => 'Order PSB sudah terdaftar sebelumnya.',
            ));
            return;
        }

        $customerIn = isset($payload['customer']) && is_array($payload['customer']) ? $payload['customer'] : array();
        $networkIn = isset($payload['network']) && is_array($payload['network']) ? $payload['network'] : array();
        $packageIn = isset($payload['package']) && is_array($payload['package']) ? $payload['package'] : array();
        $metaIn = isset($payload['meta']) && is_array($payload['meta']) ? $payload['meta'] : array();

        $custName = trim((string) (isset($customerIn['name']) ? $customerIn['name'] : ''));
        $custPhone = $this->_normalize_phone(isset($customerIn['phone']) ? (string) $customerIn['phone'] : '');
        $custAddress = trim((string) (isset($customerIn['address']) ? $customerIn['address'] : ''));
        $shareloc = trim((string) (isset($customerIn['shareloc']) ? $customerIn['shareloc'] : ''));

        $modeUserRaw = trim((string) (isset($networkIn['mode_user']) ? $networkIn['mode_user'] : ''));
        $modeUser = (strcasecmp($modeUserRaw, 'PPPOE') === 0)
            ? 'PPPOE'
            : ((strcasecmp($modeUserRaw, 'Static') === 0) ? 'Static' : '');

        $userMikrotik = trim((string) (isset($networkIn['user_mikrotik']) ? $networkIn['user_mikrotik'] : ''));
        $userProfile = trim((string) (isset($networkIn['user_profile']) ? $networkIn['user_profile'] : ''));
        if ($modeUser === 'PPPOE' && $userProfile === '' && !empty($packageIn['pppoe_profile'])) {
            $userProfile = trim((string) $packageIn['pppoe_profile']);
        }
        if ($modeUser === 'Static') {
            $userProfile = '';
        }

        $packageName = trim((string) (isset($packageIn['name']) ? $packageIn['name'] : ''));

        if ($custName === '') {
            $this->_json_response(422, array('status' => false, 'message' => 'Nama pelanggan wajib diisi.'));
            return;
        }
        if ($modeUser === '') {
            $this->_json_response(422, array('status' => false, 'message' => 'mode_user wajib PPPOE atau Static.'));
            return;
        }
        if ($userMikrotik === '') {
            $this->_json_response(422, array('status' => false, 'message' => 'user_mikrotik wajib diisi (username PPPoE atau nama Simple Queue).'));
            return;
        }
        if ($packageName === '') {
            $this->_json_response(422, array('status' => false, 'message' => 'Nama paket wajib diisi.'));
            return;
        }

        // Resolve router
        $routerIp = trim((string) (isset($networkIn['router_ip']) ? $networkIn['router_ip'] : ''));
        $routerName = trim((string) (isset($networkIn['router_name']) ? $networkIn['router_name'] : ''));
        $routerRow = $this->_resolve_router($routerIp, $routerName);
        if (empty($routerRow)) {
            $this->_json_response(422, array(
                'status' => false,
                'message' => 'Router MikroTik (' . ($routerName !== '' ? $routerName : $routerIp) . ') tidak ditemukan di tabel router billing.',
            ));
            return;
        }

        // Resolve active package_item
        $packageRow = $this->_resolve_package($packageName);
        if (empty($packageRow)) {
            $this->_json_response(422, array(
                'status' => false,
                'message' => 'Paket aktif "' . $packageName . '" tidak ditemukan di tabel package_item billing.',
            ));
            return;
        }

        // Best-effort ODP lookup
        $odpName = trim((string) (isset($networkIn['odp_name']) ? $networkIn['odp_name'] : ''));
        $odpCode = trim((string) (isset($networkIn['odp_code']) ? $networkIn['odp_code'] : ''));
        $odpPort = isset($networkIn['odp_port']) ? (int) $networkIn['odp_port'] : 0;
        $odpRow = $this->_resolve_odp($odpName, $odpCode);

        $idOdp = !empty($odpRow['id_odp']) ? (int) $odpRow['id_odp'] : 0;
        $idOdc = !empty($odpRow['code_odc']) ? (int) $odpRow['code_odc'] : 0;
        $coverageId = !empty($odpRow['coverage_odp']) ? (int) $odpRow['coverage_odp'] : 0;

        // Parse coordinates from shareloc (Indonesia bounds, matching mywifi_helper)
        $coords = $this->_extract_coordinates($shareloc);

        // Compute installation date, due_date, and max_due_isolir
        $installedAt = $this->_normalize_date(isset($metaIn['installed_at']) ? (string) $metaIn['installed_at'] : '');
        $billingSchedule = $this->_compute_due_and_isolir($installedAt);

        $defaultStatus = (string) $this->_cfg('psb_webhook_default_status', 'Aktif');
        $typePayment = (int) $this->_cfg('psb_webhook_default_type_payment', 0);
        $monthDueDate = isset($billingSchedule['month_due_date'])
            ? (int) $billingSchedule['month_due_date']
            : (int) $this->_cfg('psb_webhook_default_month_due_date', 0);
        $autoIsolir = (int) $this->_cfg('psb_webhook_default_auto_isolir', 1);
        $actionIsolir = (int) $this->_cfg('psb_webhook_default_action', 1);
        $ppnFlag = (int) $this->_cfg('psb_webhook_default_ppn', 0);
        $codeUniqueFlag = (int) $this->_cfg('psb_webhook_default_codeunique', 0);
        $createMemberUser = (bool) $this->_cfg('psb_webhook_create_member_user', true);
        $createInitialBill = (bool) $this->_cfg('psb_webhook_create_initial_bill', false);

        $company = $this->db->get('company')->row_array();
        $companyPpn = isset($company['ppn']) ? (float) $company['ppn'] : 0.0;
        $itemPrice = (int) $packageRow['price'];
        $custAmount = ($ppnFlag === 1)
            ? (int) round($itemPrice + ($itemPrice * ($companyPpn / 100)))
            : $itemPrice;

        $ipOrUserDesc = ($modeUser === 'Static' && !empty($networkIn['ip_address']))
            ? trim((string) $networkIn['ip_address'])
            : $userMikrotik;
        $macDesc = trim((string) (isset($networkIn['mac_address']) ? $networkIn['mac_address'] : ''));
        $techDesc = trim((string) (isset($metaIn['technician_name']) ? $metaIn['technician_name'] : ''));

        $descriptionParts = array(
            'Auto-PSB #' . $externalPsbId,
            $modeUser . ': ' . $ipOrUserDesc,
        );
        if ($odpName !== '') {
            $descriptionParts[] = 'ODP: ' . $odpName . ($odpPort > 0 ? ' P:' . $odpPort : '');
        }
        if ($macDesc !== '') {
            $descriptionParts[] = ($modeUser === 'PPPOE' ? 'SN: ' : 'MAC: ') . $macDesc;
        }
        if ($techDesc !== '') {
            $descriptionParts[] = 'Teknisi: ' . $techDesc;
        }
        $custDescription = implode(' | ', $descriptionParts);

        $this->db->trans_begin();

        // Re-check inside transaction to avoid race condition on concurrent retries
        $existingInTx = $this->db
            ->select('customer_id, no_services')
            ->get_where('customer', array('external_psb_id' => $externalPsbId))
            ->row_array();

        if (!empty($existingInTx)) {
            $this->db->trans_rollback();
            $this->_json_response(200, array(
                'status' => true,
                'idempotent' => true,
                'no_services' => (string) $existingInTx['no_services'],
                'customer_id' => (int) $existingInTx['customer_id'],
                'message' => 'Order PSB sudah terdaftar sebelumnya.',
            ));
            return;
        }

        $noServices = $this->_generate_unique_no_services();
        $email = $this->_generate_unique_email($noServices);
        $nowTs = time();

        $customerData = array(
            'external_psb_id' => $externalPsbId,
            'name' => htmlspecialchars($custName, ENT_QUOTES, 'UTF-8'),
            'no_services' => $noServices,
            'no_ktp' => '',
            'email' => $email,
            'no_wa' => $custPhone,
            'coverage' => $coverageId,
            'codeunique' => $codeUniqueFlag,
            'type_id' => 'KTP',
            'auto_isolir' => $autoIsolir,
            'due_date' => $billingSchedule['due_date'],
            'cust_description' => $custDescription,
            'type_payment' => $typePayment,
            'month_due_date' => $monthDueDate,
            'max_due_isolir' => $billingSchedule['max_due_isolir'],
            'register_date' => $installedAt,
            'ppn' => $ppnFlag,
            'id_odc' => $idOdc,
            'id_odp' => $idOdp,
            'no_port_odp' => $odpPort,
            'type_ip' => 0,
            'action' => $actionIsolir,
            'c_status' => $defaultStatus,
            'connection' => 0,
            'latitude' => $coords['lat'],
            'longitude' => $coords['lng'],
            'address' => htmlspecialchars($custAddress, ENT_QUOTES, 'UTF-8'),
            'user_mikrotik' => $userMikrotik,
            'user_profile' => $userProfile,
            'router' => (int) $routerRow['id'],
            'mode_user' => $modeUser,
            'cust_amount' => $custAmount,
            'created' => $nowTs,
        );

        $insertOk = $this->db->insert('customer', $customerData);
        if (!$insertOk) {
            $dbError = $this->db->error();
            $this->db->trans_rollback();

            // Handle duplicate key race on external_psb_id cleanly
            if (isset($dbError['code']) && (int) $dbError['code'] === 1062) {
                $raceRow = $this->db
                    ->select('customer_id, no_services')
                    ->get_where('customer', array('external_psb_id' => $externalPsbId))
                    ->row_array();
                if (!empty($raceRow)) {
                    $this->_json_response(200, array(
                        'status' => true,
                        'idempotent' => true,
                        'no_services' => (string) $raceRow['no_services'],
                        'customer_id' => (int) $raceRow['customer_id'],
                        'message' => 'Order PSB sudah terdaftar sebelumnya.',
                    ));
                    return;
                }
            }

            log_message('error', 'Psb_sync insert customer failed: ' . json_encode($dbError));
            $this->_json_response(500, array(
                'status' => false,
                'message' => 'Gagal menyimpan data pelanggan ke database billing.',
            ));
            return;
        }

        $customerId = (int) $this->db->insert_id();

        $serviceData = array(
            'item_id' => (int) $packageRow['p_item_id'],
            'category_id' => (int) $packageRow['category_id'],
            'no_services' => $noServices,
            'qty' => 1,
            'disc' => 0,
            'price' => $itemPrice,
            'total' => $itemPrice,
            'services_create' => $nowTs,
        );
        $this->db->insert('services', $serviceData);

        if ($createMemberUser) {
            $existingUser = $this->db->get_where('user', array('email' => $email))->num_rows();
            if ($existingUser === 0) {
                $randomPassword = bin2hex(random_bytes(12));
                $this->db->insert('user', array(
                    'name' => htmlspecialchars($custName, ENT_QUOTES, 'UTF-8'),
                    'email' => $email,
                    'image' => 'default.jpg',
                    'password' => password_hash($randomPassword, PASSWORD_DEFAULT),
                    'role_id' => 2,
                    'phone' => $custPhone,
                    'address' => htmlspecialchars($custAddress, ENT_QUOTES, 'UTF-8'),
                    'is_active' => 1,
                    'date_created' => $nowTs,
                ));
            }
        }

        if ($createInitialBill) {
            $this->_create_initial_invoice(
                $noServices,
                $packageRow,
                $billingSchedule['due_date'],
                $monthDueDate,
                $billingSchedule['max_due_isolir'],
                $ppnFlag === 1 ? $companyPpn : 0.0
            );
        }

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            log_message('error', 'Psb_sync transaction rollback for external_psb_id=' . $externalPsbId);
            $this->_json_response(500, array(
                'status' => false,
                'message' => 'Transaksi database billing gagal disimpan.',
            ));
            return;
        }

        $this->db->trans_commit();

        // Invalidate bill2-gmi ODP list cache so port occupancy updates immediately
        if ($idOdp > 0 && method_exists($this->odp_m, 'clear_cache')) {
            $this->odp_m->clear_cache();
        }

        $this->_json_response(201, array(
            'status' => true,
            'idempotent' => false,
            'no_services' => $noServices,
            'customer_id' => $customerId,
            'router_id' => (int) $routerRow['id'],
            'package_item_id' => (int) $packageRow['p_item_id'],
            'due_date' => $billingSchedule['due_date'],
            'max_due_isolir' => $billingSchedule['max_due_isolir'],
            'message' => 'Pelanggan berhasil ditambahkan ke billing.',
        ));
    }

    /**
     * Verifikasi konfigurasi webhook dan header HMAC-SHA256 + anti-replay timestamp.
     *
     * @param string $rawBody
     * @return bool
     */
    private function _authenticate($rawBody)
    {
        $enabled = (bool) $this->_cfg('psb_webhook_enabled', false);
        $expectedTenant = strtolower(trim((string) $this->_cfg('psb_webhook_tenant_code', '')));
        $secret = trim((string) $this->_cfg('psb_webhook_secret', ''));
        $tolerance = (int) $this->_cfg('psb_webhook_timestamp_tolerance', 300);
        if ($tolerance <= 0) {
            $tolerance = 300;
        }

        if (!$enabled || $expectedTenant === '' || strlen($secret) < 16 || stripos($secret, 'CHANGE_ME') !== false) {
            $this->_json_response(503, array(
                'status' => false,
                'message' => 'Webhook PSB belum dikonfigurasi aktif pada tenant ini.',
            ));
            return false;
        }

        $tenantHeader = strtolower(trim($this->_get_header('X-PSB-Tenant')));
        $timestampHeader = trim($this->_get_header('X-PSB-Timestamp'));
        $signatureHeader = strtolower(trim($this->_get_header('X-PSB-Signature')));

        if ($tenantHeader === '' || $timestampHeader === '' || $signatureHeader === '') {
            $this->_json_response(401, array(
                'status' => false,
                'message' => 'Header autentikasi X-PSB-Tenant, X-PSB-Timestamp, atau X-PSB-Signature tidak lengkap.',
            ));
            return false;
        }

        if (!hash_equals($expectedTenant, $tenantHeader)) {
            $this->_json_response(403, array(
                'status' => false,
                'message' => 'Kode tenant pada header tidak cocok dengan tenant ini.',
            ));
            return false;
        }

        if (!ctype_digit($timestampHeader)) {
            $this->_json_response(401, array(
                'status' => false,
                'message' => 'Format X-PSB-Timestamp tidak valid.',
            ));
            return false;
        }

        $ts = (int) $timestampHeader;
        if (abs(time() - $ts) > $tolerance) {
            $this->_json_response(401, array(
                'status' => false,
                'message' => 'Timestamp request kedaluwarsa (di luar batas toleransi ' . $tolerance . ' detik).',
            ));
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $timestampHeader . '.' . $rawBody, $secret);
        if (!hash_equals($expectedSignature, $signatureHeader)) {
            $this->_json_response(401, array(
                'status' => false,
                'message' => 'Signature HMAC-SHA256 tidak valid.',
            ));
            return false;
        }

        return true;
    }

    /**
     * Hitung due_date (1..28) dan max_due_isolir sesuai kebijakan:
     * jatuh tempo sehari sebelum tanggal pemasangan, isolir tepat di tanggal pemasangan.
     * Pasang tanggal 29-31 jatuh tempo tanggal 1 bulan setelah periode tagihan, isolir tanggal 2.
     *
     * @param string $installedAt Format YYYY-MM-DD
     * @return array{due_date: int, max_due_isolir: int, month_due_date?: int}
     */
    private function _compute_due_and_isolir($installedAt)
    {
        $duePolicy = $this->_cfg('psb_webhook_default_due_date', 'day_before_install');
        $defaultMaxDue = $this->_cfg('psb_webhook_default_max_due_isolir', null);

        if (is_numeric($duePolicy)) {
            $fixedDue = max(1, min(28, (int) $duePolicy));
            $fixedMax = ($defaultMaxDue !== null && is_numeric($defaultMaxDue)) ? max(0, (int) $defaultMaxDue) : 1;
            return array(
                'due_date' => $fixedDue,
                'max_due_isolir' => $fixedMax,
            );
        }

        $ts = strtotime($installedAt);
        if ($ts === false) {
            $ts = time();
        }
        $installDay = (int) date('j', $ts);

        if ($duePolicy === 'install_day') {
            return array(
                'due_date' => max(1, min(28, $installDay)),
                'max_due_isolir' => ($defaultMaxDue !== null && is_numeric($defaultMaxDue)) ? max(0, (int) $defaultMaxDue) : 0,
            );
        }

        // Default: day_before_install (jatuh tempo D-1, isolir tepat di D)
        if ($installDay <= 1) {
            // Tanggal 1: hindari due_date=0 (YYYY-MM-00 invalid); due_date=1, max_due_isolir=0 -> isolir tetap tanggal 1
            return array(
                'due_date' => 1,
                'max_due_isolir' => 0,
            );
        }

        if ($installDay > 28) {
            // Tanpa month_due_date=1, tagihan pertama sudah jatuh tempo 1-3 hari setelah pemasangan
            return array(
                'due_date' => 1,
                'max_due_isolir' => 1,
                'month_due_date' => 1,
            );
        }

        return array(
            'due_date' => $installDay - 1,
            'max_due_isolir' => 1,
        );
    }

    /**
     * @param string $routerIp
     * @param string $routerName
     * @return array<string, mixed>|null
     */
    private function _resolve_router($routerIp, $routerName)
    {
        $routers = $this->db->get('router')->result_array();
        if (empty($routers)) {
            return null;
        }

        if ($routerIp !== '') {
            foreach ($routers as $r) {
                if (isset($r['ip_address']) && strcasecmp(trim((string) $r['ip_address']), $routerIp) === 0) {
                    return $r;
                }
            }
        }

        if ($routerName !== '') {
            $normTarget = strtolower(preg_replace('/[^a-z0-9]/i', '', $routerName));
            $strippedTarget = preg_replace('/^(router|ro)/', '', $normTarget);

            foreach ($routers as $r) {
                $alias = trim((string) (isset($r['alias']) ? $r['alias'] : ''));
                $normAlias = strtolower(preg_replace('/[^a-z0-9]/i', '', $alias));
                $strippedAlias = preg_replace('/^(router|ro)/', '', $normAlias);

                if (
                    strcasecmp($alias, $routerName) === 0
                    || ($normTarget !== '' && $normAlias === $normTarget)
                    || ($strippedTarget !== '' && ($normAlias === $strippedTarget || $strippedAlias === $strippedTarget))
                ) {
                    return $r;
                }
            }

            if ($strippedTarget !== '' && strlen($strippedTarget) >= 3) {
                $partialMatches = array();
                foreach ($routers as $r) {
                    $normAlias = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) (isset($r['alias']) ? $r['alias'] : '')));
                    if ($normAlias !== '' && (strpos($normAlias, $strippedTarget) !== false || strpos($strippedTarget, $normAlias) !== false)) {
                        $partialMatches[] = $r;
                    }
                }
                if (count($partialMatches) === 1) {
                    return $partialMatches[0];
                }
            }
        }

        $defaultRouterId = (int) $this->_cfg('psb_webhook_default_router_id', 0);
        if ($defaultRouterId > 0) {
            foreach ($routers as $r) {
                if ((int) $r['id'] === $defaultRouterId) {
                    return $r;
                }
            }
        }

        // Aman dipakai sebagai fallback hanya jika tenant punya tepat 1 router
        if (count($routers) === 1) {
            return $routers[0];
        }

        return null;
    }

    /**
     * @param string $packageName
     * @return array<string, mixed>|null
     */
    private function _resolve_package($packageName)
    {
        $items = $this->db->get_where('package_item', array('is_active' => 1))->result_array();
        if (empty($items)) {
            return null;
        }

        $targetLower = strtolower(trim($packageName));
        foreach ($items as $item) {
            if (strtolower(trim((string) $item['name'])) === $targetLower) {
                return $item;
            }
        }

        $targetCompact = preg_replace('/[^a-z0-9]/', '', $targetLower);
        if ($targetCompact !== '') {
            foreach ($items as $item) {
                $itemCompact = preg_replace('/[^a-z0-9]/', '', strtolower((string) $item['name']));
                if ($itemCompact === $targetCompact) {
                    return $item;
                }
            }
        }

        // Fallback angka Mbps hanya jika cocok tepat 1 paket (tidak ambigu)
        if (preg_match('/(\d+)\s*m/i', $targetLower, $m)) {
            $targetSpeed = (int) $m[1];
            $speedMatches = array();
            foreach ($items as $item) {
                if (preg_match('/(\d+)\s*m/i', strtolower((string) $item['name']), $im) && (int) $im[1] === $targetSpeed) {
                    $speedMatches[] = $item;
                }
            }
            if (count($speedMatches) === 1) {
                return $speedMatches[0];
            }
        }

        return null;
    }

    /**
     * @param string $odpName
     * @param string $odpCode
     * @return array<string, mixed>|null
     */
    private function _resolve_odp($odpName, $odpCode)
    {
        $candidates = array();
        if ($odpName !== '') {
            $candidates[] = strtolower(trim($odpName));
        }
        if ($odpCode !== '' && !in_array(strtolower(trim($odpCode)), $candidates, true)) {
            $candidates[] = strtolower(trim($odpCode));
        }

        if (empty($candidates)) {
            return null;
        }

        $odps = $this->db->select('id_odp, code_odc, code_odp, coverage_odp')->get('m_odp')->result_array();
        foreach ($odps as $odp) {
            $dbCode = strtolower(trim((string) (isset($odp['code_odp']) ? $odp['code_odp'] : '')));
            if ($dbCode !== '' && in_array($dbCode, $candidates, true)) {
                return $odp;
            }
        }

        return null;
    }

    /**
     * @param string $rawPhone
     * @return string
     */
    private function _normalize_phone($rawPhone)
    {
        $digits = preg_replace('/[^0-9]/', '', $rawPhone);
        if ($digits === '' || $digits === null) {
            return '';
        }
        if (strpos($digits, '62') === 0) {
            return '0' . substr($digits, 2);
        }
        if (strpos($digits, '0') !== 0) {
            return '0' . $digits;
        }
        return $digits;
    }

    /**
     * @param string $rawDate
     * @return string
     */
    private function _normalize_date($rawDate)
    {
        $rawDate = trim($rawDate);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) === 1 && strtotime($rawDate) !== false) {
            return $rawDate;
        }
        try {
            $dt = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
            return $dt->format('Y-m-d');
        } catch (Throwable $e) {
            return date('Y-m-d');
        }
    }

    /**
     * Ekstrak koordinat lat/lng wilayah Indonesia dari teks atau URL Google Maps.
     *
     * @param string $shareloc
     * @return array{lat: string, lng: string}
     */
    private function _extract_coordinates($shareloc)
    {
        $lat = '';
        $lng = '';

        if ($shareloc !== '' && preg_match_all('/-?\d+\.\d+/', $shareloc, $matches) && !empty($matches[0])) {
            foreach ($matches[0] as $num) {
                $val = (float) $num;
                if ($val >= -15.0 && $val <= 10.0 && $lat === '') {
                    $lat = (string) $num;
                } elseif ($val >= 90.0 && $val <= 145.0 && $lng === '') {
                    $lng = (string) $num;
                }
            }
        }

        return array('lat' => $lat, 'lng' => $lng);
    }

    /**
     * @return string
     */
    private function _generate_unique_no_services()
    {
        $candidate = date('ymdHis');
        $tries = 0;

        while ($tries < 20) {
            $exists = $this->db->get_where('customer', array('no_services' => $candidate))->num_rows();
            if ($exists === 0) {
                return $candidate;
            }
            $candidate = (string) ((int) $candidate + 1);
            $tries++;
        }

        return date('ymdHis') . str_pad((string) mt_rand(10, 99), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param string $noServices
     * @return string
     */
    private function _generate_unique_email($noServices)
    {
        $base = 'psb-' . $noServices . '@pelanggan.local';
        $email = $base;
        $suffix = 1;

        while (
            $this->db->get_where('customer', array('email' => $email))->num_rows() > 0
            || $this->db->get_where('user', array('email' => $email))->num_rows() > 0
        ) {
            $email = 'psb-' . $noServices . '-' . $suffix . '@pelanggan.local';
            $suffix++;
        }

        return $email;
    }

    /**
     * Opsional: hanya dijalankan jika psb_webhook_create_initial_bill = true di config tenant.
     *
     * @param string $noServices
     * @param array<string, mixed> $packageRow
     * @param int $dueDate
     * @param int $monthDueDate
     * @param int $maxDueIsolir
     * @param float $ppnPercent
     * @return void
     */
    private function _create_initial_invoice($noServices, $packageRow, $dueDate, $monthDueDate, $maxDueIsolir, $ppnPercent)
    {
        $month = date('m');
        $year = date('Y');
        $invPrefix = date('ymd') . '001';

        $recent = $this->db->select('invoice')->order_by('invoice', 'DESC')->limit(1)->get('invoice')->row();
        $exists = $this->db->get_where('invoice', array('invoice' => $invPrefix))->num_rows();
        $invoiceNo = ($exists > 0 && !empty($recent)) ? ((int) $recent->invoice + 1) : (int) $invPrefix;

        $dayStr = str_pad((string) $dueDate, 2, '0', STR_PAD_LEFT);
        if ($monthDueDate === 0) {
            $invDueDate = $year . '-' . $month . '-' . $dayStr;
        } else {
            $nextTs = strtotime('next month', strtotime($year . '-' . $month . '-' . $dayStr));
            $invDueDate = date('Y-m', $nextTs) . '-' . $dayStr;
        }

        $dateIsolir = ($maxDueIsolir > 0)
            ? date('Y-m-d', strtotime('+' . $maxDueIsolir . ' day', strtotime($invDueDate)))
            : $invDueDate;

        $price = (int) $packageRow['price'];
        $amount = (int) round($price + ($price * ($ppnPercent / 100)));

        $this->db->insert('invoice', array(
            'invoice' => $invoiceNo,
            'month' => $month,
            'year' => $year,
            'i_ppn' => $ppnPercent,
            'amount' => $amount,
            'code_unique' => str_pad((string) mt_rand(1, 999), 3, '0', STR_PAD_LEFT),
            'status' => 'BELUM BAYAR',
            'no_services' => $noServices,
            'inv_due_date' => $invDueDate,
            'date_isolir' => $dateIsolir,
            'created' => time(),
        ));

        $this->db->insert('invoice_detail', array(
            'invoice_id' => $invoiceNo,
            'item_id' => (int) $packageRow['p_item_id'],
            'category_id' => (int) $packageRow['category_id'],
            'price' => $price,
            'qty' => 1,
            'total' => $price,
            'd_month' => $month,
            'd_year' => $year,
            'd_no_services' => $noServices,
        ));
    }

    /**
     * @param string $name
     * @return string
     */
    private function _get_header($name)
    {
        $val = $this->input->get_request_header($name, TRUE);
        if (is_string($val) && $val !== '') {
            return $val;
        }

        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return isset($_SERVER[$serverKey]) ? (string) $_SERVER[$serverKey] : '';
    }

    /**
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    private function _cfg($key, $default = null)
    {
        return array_key_exists($key, $this->webhookConfig) ? $this->webhookConfig[$key] : $default;
    }

    /**
     * @param int $statusCode
     * @param array<string, mixed> $payload
     * @return void
     */
    private function _json_response($statusCode, $payload)
    {
        $this->output
            ->set_status_header($statusCode)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
