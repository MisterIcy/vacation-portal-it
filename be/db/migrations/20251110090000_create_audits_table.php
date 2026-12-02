<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateAuditsTable extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('audits');
        $table
            ->addColumn('type', 'enum', [
                'values' => ['insert', 'update', 'delete'],
                'null' => false
            ])
            ->addColumn('entity_type', 'enum', [
                'values' => ['users', 'vacations'],
                'null' => false
            ])
            ->addColumn('actor_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('entity_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('details', 'json', ['null' => true])
            ->addColumn('created_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP',
                'null' => false
            ])
            // No FK on entity_id: it points at users or vacations depending on entity_type,
            // and audit rows must outlive deleted entities.
            ->addForeignKey('actor_id', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
            ->addIndex(['entity_type', 'entity_id'])
            ->addIndex(['actor_id'])
            ->addIndex(['created_at'])
            ->create();
    }
}
