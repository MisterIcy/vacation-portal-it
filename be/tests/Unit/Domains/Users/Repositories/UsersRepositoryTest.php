<?php

declare(strict_types=1);

namespace Tests\Unit\Domains\Users\Repositories;

use App\Domains\Users\Models\UserModel;
use App\Domains\Users\Models\UserRole;
use App\Domains\Users\Repositories\UsersRepository;
use App\Shared\Database;
use App\Shared\PasswordHasherArgon2id;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class UsersRepositoryTest extends TestCase
{
    public function testCreateSuccess(): void
    {
        $expectedId = 42;
        $expectedEmail = 'test@example.com';
        $expectedPassword = 'password123';
        $expectedName = 'John Doe';
        $expectedEmployeeCode = '1234567';
        $expectedRole = UserRole::Employee;
        $expectedCreatedAt = '2025-11-06 10:00:00';
        $expectedUpdatedAt = '2025-11-06 11:00:00';

        $dbMock = $this->createMock(Database::class);
        $this->mockTransactions($dbMock);
        $executes = [];
        $this->recordExecutes($dbMock, $executes, [1, 1]);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $user = new UserModel(
            null,
            $expectedEmail,
            $expectedPassword,
            $expectedName,
            $expectedEmployeeCode,
            $expectedRole
        );
        $dbMock->expects($this->once())
            ->method('lastInsertId')
            ->willReturn((string)$expectedId);
        $dbMock->expects($this->once())
            ->method('query')
            ->with($this->equalTo('SELECT created_at, updated_at FROM users WHERE id = :id'), ['id' => $expectedId])
            ->willReturn([
                ['created_at' => $expectedCreatedAt, 'updated_at' => $expectedUpdatedAt]
            ]);
        $created = $repo->create($user, 99);
        $this->assertCount(2, $executes);
        $this->assertStringStartsWith('INSERT INTO users (email, password, name, employee_code, role)', $executes[0][0]);
        $this->assertSame($expectedEmail, $executes[0][1]['email']);
        $this->assertTrue(new PasswordHasherArgon2id()->verify($expectedPassword, $executes[0][1]['password'])); // @phpstan-ignore-line
        $details = $this->assertLastExecuteIsAudit($executes, 'insert', 'users', $expectedId, 99);
        $this->assertSame($expectedEmail, $details['email']);
        $this->assertArrayNotHasKey('password', $details);
        $this->assertSame($expectedId, $created->getId());
        $this->assertSame($expectedEmail, $created->getEmail());
        $this->assertSame($expectedName, $created->getName());
        $this->assertSame($expectedEmployeeCode, $created->getEmployeeCode());
        $this->assertSame($expectedRole, $created->getRole());
        $this->assertSame($expectedCreatedAt, $created->getCreatedAt()?->format('Y-m-d H:i:s'));
        $this->assertSame($expectedUpdatedAt, $created->getUpdatedAt()?->format('Y-m-d H:i:s'));
    }

    public function testCreateUniqueConstraint(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Email ('test@example.com') or Employee code ('1234567') is already in use.");

        $dbMock = $this->createMock(Database::class);
        $this->mockTransactions($dbMock);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $user = new UserModel(null, 'test@example.com', 'password123', 'John Doe', '1234567', UserRole::Employee);
        $dbMock->expects($this->once())
            ->method('execute')
            ->willThrowException(new PDOException('Duplicate', 23000));
        $repo->create($user, 99);
    }

    public function testFindByIdSuccess(): void
    {
        $expectedId = 1;
        $expectedEmail = 'test@example.com';
        $expectedName = 'John Doe';
        $expectedEmployeeCode = '1234567';
        $expectedRole = UserRole::Employee;
        $expectedCreatedAt = '2025-11-06 10:00:00';
        $expectedUpdatedAt = '2025-11-06 11:00:00';

        $dbMock = $this->createMock(Database::class);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $dbMock->expects($this->once())
            ->method('query')
            ->with($this->equalTo('SELECT id, email, name, employee_code, role, created_at, updated_at FROM users WHERE id = :id'), ['id' => 1])
            ->willReturn([
                [
                    'id' => $expectedId,
                    'email' => $expectedEmail,
                    'name' => $expectedName,
                    'employee_code' => $expectedEmployeeCode,
                    'role' => $expectedRole->value,
                    'created_at' => $expectedCreatedAt,
                    'updated_at' => $expectedUpdatedAt
                ]
            ]);
        $user = $repo->findById($expectedId);
        $this->assertSame($expectedId, $user->getId());
        $this->assertSame($expectedEmail, $user->getEmail());
        $this->assertSame($expectedName, $user->getName());
        $this->assertSame($expectedEmployeeCode, $user->getEmployeeCode());
        $this->assertSame($expectedRole, $user->getRole());
        $this->assertSame($expectedCreatedAt, $user->getCreatedAt()?->format('Y-m-d H:i:s'));
        $this->assertSame($expectedUpdatedAt, $user->getUpdatedAt()?->format('Y-m-d H:i:s'));
    }

    public function testFindByIdNotFound(): void
    {
        $dbMock = $this->createMock(Database::class);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $dbMock->expects($this->once())
            ->method('query')
            ->willReturn([]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('User with ID 1 not found.');
        $repo->findById(1);
    }

    public function testDeleteSuccess(): void
    {
        $dbMock = $this->createMock(Database::class);
        $this->mockTransactions($dbMock);
        $executes = [];
        $this->recordExecutes($dbMock, $executes, [1, 1]);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $dbMock->expects($this->once())
            ->method('query')
            ->willReturn([['id' => 1, 'email' => 'test@example.com', 'name' => 'John Doe', 'employee_code' => '1234567', 'role' => 'employee']]);
        $repo->delete(1, 99);
        $this->assertSame(['DELETE FROM users WHERE id = :id', ['id' => 1]], $executes[0]);
        $details = $this->assertLastExecuteIsAudit($executes, 'delete', 'users', 1, 99);
        $this->assertSame('test@example.com', $details['email']);
    }

    public function testDeleteNotFound(): void
    {
        $dbMock = $this->createMock(Database::class);
        $this->mockTransactions($dbMock);
        $executes = [];
        $this->recordExecutes($dbMock, $executes, [0]);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('User with ID 1 not found.');
        $dbMock->expects($this->once())
            ->method('query')
            ->willReturn([['id' => 1, 'email' => 'test@example.com', 'name' => 'John Doe', 'employee_code' => '1234567', 'role' => 'employee']]);
        $repo->delete(1, 99);
    }

    public function testFindAll(): void
    {
        $dbMock = $this->createMock(Database::class);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $dbMock->expects($this->once())
            ->method('query')
            ->with($this->equalTo('SELECT id, email, name, employee_code, role, created_at, updated_at FROM users ORDER BY name ASC'))
            ->willReturn([
                [
                    'id' => 1,
                    'email' => 'test@example.com',
                    'name' => 'John Doe',
                    'employee_code' => '1234567',
                    'role' => 'employee',
                    'created_at' => '2025-11-06 10:00:00',
                    'updated_at' => '2025-11-06 10:00:00'
                ],
                [
                    'id' => 2,
                    'email' => 'manager@example.com',
                    'name' => 'Jane Manager',
                    'employee_code' => '7654321',
                    'role' => 'manager',
                    'created_at' => '2025-11-06 11:00:00',
                    'updated_at' => '2025-11-06 11:00:00'
                ]
            ]);
        $collection = $repo->findAll();
        $this->assertCount(2, $collection->jsonSerialize());
        /** @var array<int, array<string, mixed>> $users */
        $users = $collection->jsonSerialize();
        $this->assertSame('test@example.com', $users[0]['email']);
        $this->assertSame('manager@example.com', $users[1]['email']);
    }

    public function testUpdateSuccessWithPassword(): void
    {
        $expectedId = 1;
        $expectedEmail = 'test@example.com';
        $expectedName = 'John Doe';
        $expectedEmployeeCode = '1234567';
        $expectedRole = UserRole::Employee;
        $expectedCreatedAt = '2025-11-06 10:00:00';
        $expectedUpdatedAt = '2025-11-06 11:00:00';

        $originalEmail = 'old@example.com';
        $originalPassword = 'oldpassword';
        $originalName = 'Jone Doe';
        $originalRole = UserRole::Manager;

        $dbMock = $this->createMock(Database::class);
        $this->mockTransactions($dbMock);
        $executes = [];
        $this->recordExecutes($dbMock, $executes, [1, 1]);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $user = new UserModel(
            $expectedId,
            $originalEmail,
            $originalPassword,
            $originalName,
            $expectedEmployeeCode,
            $originalRole
        );
        $dbMock->expects($this->exactly(2))
            ->method('query')
            ->willReturnOnConsecutiveCalls([
                [
                    'id' => 1,
                    'email' => 'before@example.com',
                    'name' => 'Before Name',
                    'employee_code' => '1234567',
                    'role' => 'manager',
                    'created_at' => '2025-11-06 10:00:00',
                    'updated_at' => '2025-11-06 10:00:00'
                ]
            ], [
                [
                    'id' => $expectedId,
                    'email' => $expectedEmail,
                    'name' => $expectedName,
                    'employee_code' => $expectedEmployeeCode,
                    'role' => $expectedRole->value,
                    'created_at' => $expectedCreatedAt,
                    'updated_at' => $expectedUpdatedAt
                ]
            ]);
        $updated = $repo->update($user, 99);
        $this->assertSame('UPDATE users SET email = :email, name = :name, role = :role, password = :password WHERE id = :id', $executes[0][0]);
        $this->assertSame($originalEmail, $executes[0][1]['email']);
        $this->assertTrue(new PasswordHasherArgon2id()->verify($originalPassword, $executes[0][1]['password'])); // @phpstan-ignore-line
        $details = $this->assertLastExecuteIsAudit($executes, 'update', 'users', $expectedId, 99);
        $this->assertSame(['old' => 'before@example.com', 'new' => $expectedEmail], $details['changes']['email']); // @phpstan-ignore-line
        $this->assertSame('changed', $details['changes']['password']); // @phpstan-ignore-line
        $this->assertSame($expectedId, $updated->getId());
        $this->assertSame($expectedEmail, $updated->getEmail());
        $this->assertSame($expectedName, $updated->getName());
        $this->assertSame($expectedEmployeeCode, $updated->getEmployeeCode());
        $this->assertSame($expectedRole, $updated->getRole());
        $this->assertSame($expectedCreatedAt, $updated->getCreatedAt()?->format('Y-m-d H:i:s'));
        $this->assertSame($expectedUpdatedAt, $updated->getUpdatedAt()?->format('Y-m-d H:i:s'));
    }

    public function testUpdateSuccessWithoutPassword(): void
    {
        $dbMock = $this->createMock(Database::class);
        $this->mockTransactions($dbMock);
        $executes = [];
        $this->recordExecutes($dbMock, $executes, [1, 1]);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $user = new UserModel(1, 'test@example.com', null, 'John Doe', '1234567', UserRole::Employee);
        $dbMock->expects($this->exactly(2))
            ->method('query')
            ->willReturnOnConsecutiveCalls([
                [
                    'id' => 1,
                    'email' => 'before@example.com',
                    'name' => 'Before Name',
                    'employee_code' => '1234567',
                    'role' => 'manager',
                    'created_at' => '2025-11-06 10:00:00',
                    'updated_at' => '2025-11-06 10:00:00'
                ]
            ], [
                [
                    'id' => 1,
                    'email' => 'test@example.com',
                    'name' => 'John Doe',
                    'employee_code' => '1234567',
                    'role' => 'employee',
                    'created_at' => '2025-11-06 10:00:00',
                    'updated_at' => '2025-11-06 10:00:00'
                ]
            ]);
        $updated = $repo->update($user, 99);
        $this->assertStringNotContainsString('password', $executes[0][0]);
        $this->assertArrayNotHasKey('password', $executes[0][1]);
        $details = $this->assertLastExecuteIsAudit($executes, 'update', 'users', 1, 99);
        $this->assertArrayNotHasKey('password', $details['changes']); // @phpstan-ignore-line
        $this->assertSame(1, $updated->getId());
    }

    public function testUpdateUniqueConstraint(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Email 'test@example.com' is already in use.");

        $dbMock = $this->createMock(Database::class);
        $this->mockTransactions($dbMock);
        $repo = new UsersRepository($dbMock, new PasswordHasherArgon2id());
        $user = new UserModel(1, 'test@example.com', null, 'John Doe', '1234567', UserRole::Employee);
        $dbMock->method('query')->willReturn([
                [
                    'id' => 1,
                    'email' => 'before@example.com',
                    'name' => 'Before Name',
                    'employee_code' => '1234567',
                    'role' => 'manager',
                    'created_at' => '2025-11-06 10:00:00',
                    'updated_at' => '2025-11-06 10:00:00'
                ]
            ]);
        $dbMock->expects($this->once())
            ->method('execute')
            ->willThrowException(new PDOException('Duplicate', 23000));
        $repo->update($user, 99);
    }

    /**
     * Makes Database::transaction() run its callback, like the real implementation.
     */
    private function mockTransactions(Database&MockObject $dbMock): void
    {
        $dbMock->method('transaction')->willReturnCallback(fn (callable $callback) => $callback());
    }

    /**
     * Records every execute() call as [sql, params] in $executes and returns the given row counts in order.
     *
     * @param list<array{string, array<string, mixed>}> $executes
     * @param list<int> $rowCounts
     */
    private function recordExecutes(Database&MockObject $dbMock, array &$executes, array $rowCounts = [1, 1]): void
    {
        $dbMock->method('execute')->willReturnCallback(function (string $sql, array $params = []) use (&$executes, &$rowCounts): int {
            $executes[] = [$sql, $params];

            return array_shift($rowCounts) ?? 1;
        });
    }

    /**
     * @param list<array{string, array<string, mixed>}> $executes
     * @return array<string, mixed>
     */
    private function assertLastExecuteIsAudit(array $executes, string $type, string $entityType, int $entityId, ?int $actorId): array
    {
        $last = end($executes);
        $this->assertIsArray($last);
        [$sql, $params] = $last;
        $this->assertStringStartsWith('INSERT INTO audits', $sql);
        $this->assertSame($type, $params['type']);
        $this->assertSame($entityType, $params['entity_type']);
        $this->assertSame($entityId, $params['entity_id']);
        $this->assertSame($actorId, $params['actor_id']);
        $this->assertIsString($params['details']);

        /** @var array<string, mixed> $details */
        $details = json_decode($params['details'], true, 512, JSON_THROW_ON_ERROR);

        return $details;
    }
}
