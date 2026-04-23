<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260422023000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Seed demo data for active users export report';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM "order"');
        $this->addSql('DELETE FROM "user"');

        $this->addSql("INSERT INTO \"user\" (email, created_at, is_active) VALUES ('vip@example.com', '2024-01-05 10:00:00', 1)");
        $this->addSql("INSERT INTO \"user\" (email, created_at, is_active) VALUES ('regular@example.com', '2024-01-06 10:00:00', 1)");
        $this->addSql("INSERT INTO \"user\" (email, created_at, is_active) VALUES ('inactive@example.com', '2024-01-07 10:00:00', 0)");
        $this->addSql("INSERT INTO \"user\" (email, created_at, is_active) VALUES ('pendingonly@example.com', '2024-01-08 10:00:00', 1)");
        $this->addSql("INSERT INTO \"user\" (email, created_at, is_active) VALUES ('edge1000@example.com', '2024-01-09 10:00:00', 1)");

        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'vip@example.com'), 3000.00, 'paid', '2024-02-01 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'vip@example.com'), 2500.00, 'paid', '2024-03-01 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'regular@example.com'), 700.00, 'paid', '2024-04-01 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'regular@example.com'), 600.00, 'paid', '2024-05-01 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'regular@example.com'), 9999.00, 'canceled', '2024-06-02 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'regular@example.com'), 10000.00, 'paid', '2025-01-01 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'inactive@example.com'), 9000.00, 'paid', '2024-06-01 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'pendingonly@example.com'), 7000.00, 'pending', '2024-07-01 10:00:00')");
        $this->addSql("INSERT INTO \"order\" (user_id, amount, status, created_at) VALUES ((SELECT id FROM \"user\" WHERE email = 'edge1000@example.com'), 1000.00, 'paid', '2024-08-01 10:00:00')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM \"order\" WHERE user_id IN (SELECT id FROM \"user\" WHERE email IN ('vip@example.com', 'regular@example.com', 'inactive@example.com', 'pendingonly@example.com', 'edge1000@example.com'))");
        $this->addSql("DELETE FROM \"user\" WHERE email IN ('vip@example.com', 'regular@example.com', 'inactive@example.com', 'pendingonly@example.com', 'edge1000@example.com')");
    }
}
