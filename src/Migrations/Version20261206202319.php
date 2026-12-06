<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206202319 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE card_tokens (id VARCHAR(32) NOT NULL, type VARCHAR(16) NOT NULL, number CLOB NOT NULL, first_six_digits VARCHAR(6) NOT NULL, last_four_digits VARCHAR(4) NOT NULL, holder_name VARCHAR(64) NOT NULL, holder_document VARCHAR(32) DEFAULT NULL, exp_month INTEGER NOT NULL, exp_year INTEGER NOT NULL, cvv VARCHAR(4) DEFAULT NULL, brand VARCHAR(20) NOT NULL, label VARCHAR(64) DEFAULT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE card_tokens');
    }
}
