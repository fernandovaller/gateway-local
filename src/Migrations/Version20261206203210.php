<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206203210 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE api_request_logs (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, method VARCHAR(10) NOT NULL, path VARCHAR(255) NOT NULL, query_string VARCHAR(255) DEFAULT NULL, headers CLOB DEFAULT NULL, request_body CLOB DEFAULT NULL, status INTEGER NOT NULL, response_body CLOB DEFAULT NULL, duration_ms INTEGER DEFAULT NULL, key_label VARCHAR(80) DEFAULT NULL, created_at DATETIME NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE api_request_logs');
    }
}
