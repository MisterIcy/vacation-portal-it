<?php

declare(strict_types=1);

namespace App\Domains\Audit\Repositories;

use App\Domains\Audit\Models\AuditEntity;
use App\Domains\Audit\Models\AuditType;
use App\Shared\Database;

abstract readonly class AuditableRepository
{
    public function __construct(protected Database $db)
    {
    }

    /**
     * Records a change to a users/vacations row in the audits table.
     *
     * @param int|null $currentUserId User who performed the change (null for system actions)
     * @param array<string, mixed>|null $details Extra info, e.g. changed fields as old/new values
     * @throws \JsonException
     */
    protected function audit(
        AuditType $type,
        AuditEntity $entityType,
        int $entityId,
        ?int $currentUserId,
        ?array $details = null
    ): void {
        $sql = "INSERT INTO audits (type, entity_type, actor_id, entity_id, details)
                VALUES (:type, :entity_type, :actor_id, :entity_id, :details)";

        $this->db->execute($sql, [
            'type' => $type->value,
            'entity_type' => $entityType->value,
            'actor_id' => $currentUserId,
            'entity_id' => $entityId,
            'details' => $details === null ? null : json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }
}
