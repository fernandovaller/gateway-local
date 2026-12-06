<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206205659 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE webhook_endpoints ADD COLUMN chaos_mode VARCHAR(10) NOT NULL');
        $this->addSql('ALTER TABLE webhook_endpoints ADD COLUMN chaos_seconds INTEGER NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__webhook_endpoints AS SELECT id, url, events, enabled, created_at, api_key_id FROM webhook_endpoints');
        $this->addSql('DROP TABLE webhook_endpoints');
        $this->addSql('CREATE TABLE webhook_endpoints (id VARCHAR(32) NOT NULL, url CLOB NOT NULL, events CLOB NOT NULL, enabled BOOLEAN NOT NULL, created_at DATETIME NOT NULL, api_key_id INTEGER DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_E95677CC8BE312B3 FOREIGN KEY (api_key_id) REFERENCES api_keys (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO webhook_endpoints (id, url, events, enabled, created_at, api_key_id) SELECT id, url, events, enabled, created_at, api_key_id FROM __temp__webhook_endpoints');
        $this->addSql('DROP TABLE __temp__webhook_endpoints');
        $this->addSql('CREATE INDEX IDX_E95677CC8BE312B3 ON webhook_endpoints (api_key_id)');
    }
}
