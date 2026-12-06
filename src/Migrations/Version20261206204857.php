<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206204857 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE payment_links (id VARCHAR(40) NOT NULL, type VARCHAR(255) NOT NULL, name VARCHAR(64) DEFAULT NULL, accepted_payment_methods CLOB NOT NULL, items CLOB NOT NULL, total_cost INTEGER NOT NULL, expires_at DATETIME DEFAULT NULL, max_sessions INTEGER DEFAULT NULL, max_paid_sessions INTEGER DEFAULT NULL, total_sessions INTEGER NOT NULL, total_paid_sessions INTEGER NOT NULL, status VARCHAR(16) NOT NULL, success_url VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TEMPORARY TABLE __temp__api_request_logs AS SELECT id, method, path, query_string, headers, request_body, status, response_body, duration_ms, key_label, created_at FROM api_request_logs');
        $this->addSql('DROP TABLE api_request_logs');
        $this->addSql('CREATE TABLE api_request_logs (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, method VARCHAR(10) NOT NULL, path VARCHAR(255) NOT NULL, query_string VARCHAR(255) DEFAULT NULL, headers CLOB DEFAULT NULL, request_body CLOB DEFAULT NULL, status INTEGER NOT NULL, response_body CLOB DEFAULT NULL, duration_ms INTEGER DEFAULT NULL, key_label VARCHAR(80) DEFAULT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('INSERT INTO api_request_logs (id, method, path, query_string, headers, request_body, status, response_body, duration_ms, key_label, created_at) SELECT id, method, path, query_string, headers, request_body, status, response_body, duration_ms, key_label, created_at FROM __temp__api_request_logs');
        $this->addSql('DROP TABLE __temp__api_request_logs');
        $this->addSql('CREATE INDEX idx_request_logs_created ON api_request_logs (created_at)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__card_tokens AS SELECT id, type, number, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, cvv, brand, label, created_at, expires_at FROM card_tokens');
        $this->addSql('DROP TABLE card_tokens');
        $this->addSql('CREATE TABLE card_tokens (id VARCHAR(32) NOT NULL, type VARCHAR(16) NOT NULL, number CLOB NOT NULL, first_six_digits VARCHAR(6) NOT NULL, last_four_digits VARCHAR(4) NOT NULL, holder_name VARCHAR(64) NOT NULL, holder_document VARCHAR(32) DEFAULT NULL, exp_month INTEGER NOT NULL, exp_year INTEGER NOT NULL, cvv VARCHAR(4) DEFAULT NULL, brand VARCHAR(20) NOT NULL, label VARCHAR(64) DEFAULT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, PRIMARY KEY (id))');
        $this->addSql('INSERT INTO card_tokens (id, type, number, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, cvv, brand, label, created_at, expires_at) SELECT id, type, number, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, cvv, brand, label, created_at, expires_at FROM __temp__card_tokens');
        $this->addSql('DROP TABLE __temp__card_tokens');
        $this->addSql('CREATE INDEX idx_card_tokens_expires ON card_tokens (expires_at)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__webhook_deliveries AS SELECT id, event, payload, entity_id, status, attempts, next_attempt_at, last_response_status, last_response_body, created_at, delivered_at, endpoint_id FROM webhook_deliveries');
        $this->addSql('DROP TABLE webhook_deliveries');
        $this->addSql('CREATE TABLE webhook_deliveries (id VARCHAR(32) NOT NULL, event VARCHAR(255) NOT NULL, payload CLOB NOT NULL, entity_id VARCHAR(32) DEFAULT NULL, status VARCHAR(16) NOT NULL, attempts INTEGER NOT NULL, next_attempt_at DATETIME DEFAULT NULL, last_response_status INTEGER DEFAULT NULL, last_response_body CLOB DEFAULT NULL, created_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, endpoint_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_3681F32D21AF7E36 FOREIGN KEY (endpoint_id) REFERENCES webhook_endpoints (id) ON UPDATE NO ACTION ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO webhook_deliveries (id, event, payload, entity_id, status, attempts, next_attempt_at, last_response_status, last_response_body, created_at, delivered_at, endpoint_id) SELECT id, event, payload, entity_id, status, attempts, next_attempt_at, last_response_status, last_response_body, created_at, delivered_at, endpoint_id FROM __temp__webhook_deliveries');
        $this->addSql('DROP TABLE __temp__webhook_deliveries');
        $this->addSql('CREATE INDEX IDX_3681F32D21AF7E36 ON webhook_deliveries (endpoint_id)');
        $this->addSql('CREATE INDEX idx_deliveries_due ON webhook_deliveries (status, next_attempt_at)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE payment_links');
        $this->addSql('CREATE TEMPORARY TABLE __temp__api_request_logs AS SELECT id, method, path, query_string, headers, request_body, status, response_body, duration_ms, key_label, created_at FROM api_request_logs');
        $this->addSql('DROP TABLE api_request_logs');
        $this->addSql('CREATE TABLE api_request_logs (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, method VARCHAR(10) NOT NULL, path VARCHAR(255) NOT NULL, query_string VARCHAR(255) DEFAULT NULL, headers CLOB DEFAULT NULL, request_body CLOB DEFAULT NULL, status INTEGER NOT NULL, response_body CLOB DEFAULT NULL, duration_ms INTEGER DEFAULT NULL, key_label VARCHAR(80) DEFAULT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('INSERT INTO api_request_logs (id, method, path, query_string, headers, request_body, status, response_body, duration_ms, key_label, created_at) SELECT id, method, path, query_string, headers, request_body, status, response_body, duration_ms, key_label, created_at FROM __temp__api_request_logs');
        $this->addSql('DROP TABLE __temp__api_request_logs');
        $this->addSql('CREATE TEMPORARY TABLE __temp__card_tokens AS SELECT id, type, number, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, cvv, brand, label, created_at, expires_at FROM card_tokens');
        $this->addSql('DROP TABLE card_tokens');
        $this->addSql('CREATE TABLE card_tokens (id VARCHAR(32) NOT NULL, type VARCHAR(16) NOT NULL, number CLOB NOT NULL, first_six_digits VARCHAR(6) NOT NULL, last_four_digits VARCHAR(4) NOT NULL, holder_name VARCHAR(64) NOT NULL, holder_document VARCHAR(32) DEFAULT NULL, exp_month INTEGER NOT NULL, exp_year INTEGER NOT NULL, cvv VARCHAR(4) DEFAULT NULL, brand VARCHAR(20) NOT NULL, label VARCHAR(64) DEFAULT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, PRIMARY KEY (id))');
        $this->addSql('INSERT INTO card_tokens (id, type, number, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, cvv, brand, label, created_at, expires_at) SELECT id, type, number, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, cvv, brand, label, created_at, expires_at FROM __temp__card_tokens');
        $this->addSql('DROP TABLE __temp__card_tokens');
        $this->addSql('CREATE TEMPORARY TABLE __temp__webhook_deliveries AS SELECT id, event, payload, entity_id, status, attempts, next_attempt_at, last_response_status, last_response_body, created_at, delivered_at, endpoint_id FROM webhook_deliveries');
        $this->addSql('DROP TABLE webhook_deliveries');
        $this->addSql('CREATE TABLE webhook_deliveries (id VARCHAR(32) NOT NULL, event VARCHAR(255) NOT NULL, payload CLOB NOT NULL, entity_id VARCHAR(32) DEFAULT NULL, status VARCHAR(16) NOT NULL, attempts INTEGER NOT NULL, next_attempt_at DATETIME DEFAULT NULL, last_response_status INTEGER DEFAULT NULL, last_response_body CLOB DEFAULT NULL, created_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, endpoint_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_3681F32D21AF7E36 FOREIGN KEY (endpoint_id) REFERENCES webhook_endpoints (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO webhook_deliveries (id, event, payload, entity_id, status, attempts, next_attempt_at, last_response_status, last_response_body, created_at, delivered_at, endpoint_id) SELECT id, event, payload, entity_id, status, attempts, next_attempt_at, last_response_status, last_response_body, created_at, delivered_at, endpoint_id FROM __temp__webhook_deliveries');
        $this->addSql('DROP TABLE __temp__webhook_deliveries');
        $this->addSql('CREATE INDEX IDX_3681F32D21AF7E36 ON webhook_deliveries (endpoint_id)');
    }
}
