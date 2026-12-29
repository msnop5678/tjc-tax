<?php
declare(strict_types=1);

/**
 * Opn Payments (Omise) REST API — https://docs.opn.ooo
 * ยืนยันตัวตนด้วย HTTP Basic: คีย์เป็น username รหัสผ่านว่าง
 */
final class OmiseClient
{
    /** ระบุเวอร์ชันทุกคำขอ ไม่ให้รูปแบบข้อมูลเปลี่ยนตามค่าที่ตั้งในบัญชี Opn */
    private const API_VERSION = '2019-05-29';

    public function __construct(private array $cfg) {}

    public static function fromConfig(): self
    {
        return new self($GLOBALS['config']['payment']['omise']);
    }

    public function isConfigured(): bool
    {
        return $this->cfg['public_key'] !== '' && $this->cfg['secret_key'] !== '';
    }

    public function isTestMode(): bool
    {
        return str_starts_with($this->cfg['secret_key'], 'skey_test_');
    }

    public function publicKey(): string { return $this->cfg['public_key']; }

    /** สร้าง source PromptPay (ใช้ public key ตามเอกสาร Opn) */
    public function createSource(int $amountSatang, string $type): array
    {
        return $this->request('POST', '/sources', ['amount' => $amountSatang, 'currency' => 'thb', 'type' => $type], $this->cfg['public_key']);
    }

    /** สร้าง charge จาก source (PromptPay) หรือ card token (บัตร) */
    public function createCharge(array $params): array
    {
        return $this->request('POST', '/charges', $params);
    }

    public function retrieveCharge(string $chargeId): array
    {
        self::assertId($chargeId);
        return $this->request('GET', '/charges/' . $chargeId);
    }

    /** charge ตั้งแต่เวลา $from (unix) ใหม่สุดก่อน หน้าละ 100 รายการ (สูงสุดที่ Opn ให้) */
    public function listCharges(int $from, int $offset = 0): array
    {
        return $this->request('GET', '/charges?' . http_build_query([
            'from' => gmdate('Y-m-d\TH:i:s\Z', $from), 'limit' => 100, 'offset' => $offset, 'order' => 'reverse_chronological']));
    }

    /** โหมดทดสอบเท่านั้น: ทำเครื่องหมายว่าลูกค้าจ่าย PromptPay แล้ว */
    public function markAsPaid(string $chargeId): array
    {
        if (!$this->isTestMode()) throw new RuntimeException('mark_as_paid ใช้ได้เฉพาะโหมดทดสอบ');
        self::assertId($chargeId);
        return $this->request('POST', '/charges/' . $chargeId . '/mark_as_paid');
    }

    private static function assertId(string $id): void
    {
        if (!preg_match('/^chrg_[A-Za-z0-9_]+$/', $id)) throw new InvalidArgumentException('charge id ไม่ถูกต้อง');
    }

    private function request(string $method, string $path, array $params = [], ?string $key = null): array
    {
        if (!$this->isConfigured()) throw new RuntimeException('ยังไม่ได้ตั้งค่าคีย์ Opn Payments');
        $ch = curl_init(rtrim($this->cfg['api_base'], '/') . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_USERPWD        => ($key ?? $this->cfg['secret_key']) . ':',
            CURLOPT_TIMEOUT        => (int) $this->cfg['timeout'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'User-Agent: TJCTax/1.0', 'Omise-Version: ' . self::API_VERSION],
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($method !== 'GET' && $params) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            throw new RuntimeException("เชื่อมต่อ Opn Payments ไม่ได้: $err");
        }
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $json = json_decode($body, true);
        if (!is_array($json)) throw new RuntimeException("Opn ตอบกลับไม่ถูกต้อง (HTTP $code)");
        if (($json['object'] ?? '') === 'error' || $code >= 400) {
            throw new OmiseApiError((string) ($json['message'] ?? "HTTP $code"), (string) ($json['code'] ?? ''), $code);
        }
        return $json;
    }
}

final class OmiseApiError extends RuntimeException
{
    public function __construct(string $message, public readonly string $omiseCode, int $http)
    {
        parent::__construct($message, $http);
    }
}
