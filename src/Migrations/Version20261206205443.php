<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206205443 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE api_keys ADD COLUMN behaviors CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__api_keys AS SELECT id, "key", label, active, created_at, last_used_at FROM api_keys');
        $this->addSql('DROP TABLE api_keys');
        $this->addSql('CREATE TABLE api_keys (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, "key" VARCHAR(80) NOT NULL, label VARCHAR(120) NOT NULL, active BOOLEAN NOT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL)');
        $this->addSql('INSERT INTO api_keys (id, "key", label, active, created_at, last_used_at) SELECT id, "key", label, active, created_at, last_used_at FROM __temp__api_keys');
        $this->addSql('DROP TABLE __temp__api_keys');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9579321F8A90ABA9 ON api_keys ("key")');
    }
}
