<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\IncomingRequest;

/**
 * Audit log append-only (database.md §2.7). Data biometrik/rahasia tidak boleh masuk before/after.
 */
class AuditLogger
{
    private const REDACTED_KEYS = [
        'password', 'password_hash', 'pin_hash', 'embedding_enc', 'national_id_enc',
        'bank_account_no_enc', 'national_id', 'bank_account_no', 'descriptor', 'descriptors', 'photo',
    ];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly ?IncomingRequest $request = null,
    ) {
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function log(?string $actorUserId, string $action, string $entity, ?string $entityId, ?array $before = null, ?array $after = null): void
    {
        $this->db->table('audit_logs')->insert([
            'actor_user_id' => $actorUserId,
            'action'        => $action,
            'entity'        => $entity,
            'entity_id'     => $entityId,
            'before_data'   => $before === null ? null : json_encode($this->redact($before), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'after_data'    => $after === null ? null : json_encode($this->redact($after), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'ip'            => $this->request?->getIPAddress(),
            'user_agent'    => $this->request === null ? null : mb_substr((string) $this->request->getUserAgent(), 0, 300),
            'created_at'    => Clock::nowDb(),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array((string) $key, self::REDACTED_KEYS, true)) {
                $data[$key] = $value === null ? null : '[disembunyikan]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }
}
