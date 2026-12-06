<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206193649 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE webhook_deliveries (id VARCHAR(32) NOT NULL, event VARCHAR(255) NOT NULL, payload CLOB NOT NULL, entity_id VARCHAR(32) DEFAULT NULL, status VARCHAR(16) NOT NULL, attempts INTEGER NOT NULL, next_attempt_at DATETIME DEFAULT NULL, last_response_status INTEGER DEFAULT NULL, last_response_body CLOB DEFAULT NULL, created_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, endpoint_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_3681F32D21AF7E36 FOREIGN KEY (endpoint_id) REFERENCES webhook_endpoints (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_3681F32D21AF7E36 ON webhook_deliveries (endpoint_id)');
        $this->addSql('CREATE TABLE webhook_endpoints (id VARCHAR(32) NOT NULL, url CLOB NOT NULL, events CLOB NOT NULL, enabled BOOLEAN NOT NULL, created_at DATETIME NOT NULL, api_key_id INTEGER DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_E95677CC8BE312B3 FOREIGN KEY (api_key_id) REFERENCES api_keys (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_E95677CC8BE312B3 ON webhook_endpoints (api_key_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__cards AS SELECT id, brand, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, label, status, billing_address, created_at, customer_id FROM cards');
        $this->addSql('DROP TABLE cards');
        $this->addSql('CREATE TABLE cards (id VARCHAR(32) NOT NULL, brand VARCHAR(16) NOT NULL, first_six_digits VARCHAR(6) NOT NULL, last_four_digits VARCHAR(4) NOT NULL, holder_name VARCHAR(64) NOT NULL, holder_document VARCHAR(32) DEFAULT NULL, exp_month INTEGER NOT NULL, exp_year INTEGER NOT NULL, label VARCHAR(32) DEFAULT NULL, status VARCHAR(255) NOT NULL, billing_address CLOB DEFAULT NULL, created_at DATETIME NOT NULL, customer_id VARCHAR(32) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_4C258FD9395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO cards (id, brand, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, label, status, billing_address, created_at, customer_id) SELECT id, brand, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, label, status, billing_address, created_at, customer_id FROM __temp__cards');
        $this->addSql('DROP TABLE __temp__cards');
        $this->addSql('CREATE INDEX IDX_4C258FD9395C3F3 ON cards (customer_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__charges AS SELECT id, status, payment_method, amount, paid_amount, canceled_amount, metadata, created_at, updated_at, order_id, card_id, last_transaction_id FROM charges');
        $this->addSql('DROP TABLE charges');
        $this->addSql('CREATE TABLE charges (id VARCHAR(32) NOT NULL, status VARCHAR(16) NOT NULL, payment_method VARCHAR(24) NOT NULL, amount INTEGER NOT NULL, paid_amount INTEGER NOT NULL, canceled_amount INTEGER NOT NULL, metadata CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, order_id VARCHAR(32) NOT NULL, card_id VARCHAR(32) DEFAULT NULL, last_transaction_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_3AEF501A41C7C28B FOREIGN KEY (last_transaction_id) REFERENCES transactions (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3AEF501A8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3AEF501A4ACC9A20 FOREIGN KEY (card_id) REFERENCES cards (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO charges (id, status, payment_method, amount, paid_amount, canceled_amount, metadata, created_at, updated_at, order_id, card_id, last_transaction_id) SELECT id, status, payment_method, amount, paid_amount, canceled_amount, metadata, created_at, updated_at, order_id, card_id, last_transaction_id FROM __temp__charges');
        $this->addSql('DROP TABLE __temp__charges');
        $this->addSql('CREATE INDEX IDX_3AEF501A41C7C28B ON charges (last_transaction_id)');
        $this->addSql('CREATE INDEX IDX_3AEF501A4ACC9A20 ON charges (card_id)');
        $this->addSql('CREATE INDEX IDX_3AEF501A8D9F6D38 ON charges (order_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__orders AS SELECT id, code, name, amount, paid_amount, status, closed, metadata, paid_at, created_at, updated_at, customer_id FROM orders');
        $this->addSql('DROP TABLE orders');
        $this->addSql('CREATE TABLE orders (id VARCHAR(32) NOT NULL, code VARCHAR(52) DEFAULT NULL, name VARCHAR(120) DEFAULT NULL, amount INTEGER NOT NULL, paid_amount INTEGER NOT NULL, status VARCHAR(16) NOT NULL, closed BOOLEAN NOT NULL, metadata CLOB DEFAULT NULL, paid_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, customer_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_E52FFDEE9395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO orders (id, code, name, amount, paid_amount, status, closed, metadata, paid_at, created_at, updated_at, customer_id) SELECT id, code, name, amount, paid_amount, status, closed, metadata, paid_at, created_at, updated_at, customer_id FROM __temp__orders');
        $this->addSql('DROP TABLE __temp__orders');
        $this->addSql('CREATE INDEX IDX_E52FFDEE9395C3F3 ON orders (customer_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__transactions AS SELECT id, transaction_type, status, amount, success, installments, statement_descriptor, operation_type, acquirer_name, acquirer_tid, acquirer_nsu, acquirer_auth_code, acquirer_return_code, acquirer_message, gateway_response, qr_code, qr_code_url, expires_in, additional_information, line, url, due_at, instructions, created_at, updated_at, charge_id, card_id FROM transactions');
        $this->addSql('DROP TABLE transactions');
        $this->addSql('CREATE TABLE transactions (id VARCHAR(32) NOT NULL, transaction_type VARCHAR(24) NOT NULL, status VARCHAR(24) NOT NULL, amount INTEGER NOT NULL, success BOOLEAN NOT NULL, installments INTEGER NOT NULL, statement_descriptor VARCHAR(22) DEFAULT NULL, operation_type VARCHAR(24) DEFAULT NULL, acquirer_name VARCHAR(32) DEFAULT NULL, acquirer_tid VARCHAR(32) DEFAULT NULL, acquirer_nsu VARCHAR(32) DEFAULT NULL, acquirer_auth_code VARCHAR(32) DEFAULT NULL, acquirer_return_code VARCHAR(32) DEFAULT NULL, acquirer_message VARCHAR(255) DEFAULT NULL, gateway_response CLOB DEFAULT NULL, qr_code CLOB DEFAULT NULL, qr_code_url CLOB DEFAULT NULL, expires_in INTEGER DEFAULT NULL, additional_information CLOB DEFAULT NULL, line VARCHAR(60) DEFAULT NULL, url CLOB DEFAULT NULL, due_at DATETIME DEFAULT NULL, instructions VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, charge_id VARCHAR(32) NOT NULL, card_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_EAA81A4C55284914 FOREIGN KEY (charge_id) REFERENCES charges (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_EAA81A4C4ACC9A20 FOREIGN KEY (card_id) REFERENCES cards (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO transactions (id, transaction_type, status, amount, success, installments, statement_descriptor, operation_type, acquirer_name, acquirer_tid, acquirer_nsu, acquirer_auth_code, acquirer_return_code, acquirer_message, gateway_response, qr_code, qr_code_url, expires_in, additional_information, line, url, due_at, instructions, created_at, updated_at, charge_id, card_id) SELECT id, transaction_type, status, amount, success, installments, statement_descriptor, operation_type, acquirer_name, acquirer_tid, acquirer_nsu, acquirer_auth_code, acquirer_return_code, acquirer_message, gateway_response, qr_code, qr_code_url, expires_in, additional_information, line, url, due_at, instructions, created_at, updated_at, charge_id, card_id FROM __temp__transactions');
        $this->addSql('DROP TABLE __temp__transactions');
        $this->addSql('CREATE INDEX IDX_EAA81A4C4ACC9A20 ON transactions (card_id)');
        $this->addSql('CREATE INDEX IDX_EAA81A4C55284914 ON transactions (charge_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE webhook_deliveries');
        $this->addSql('DROP TABLE webhook_endpoints');
        $this->addSql('CREATE TEMPORARY TABLE __temp__cards AS SELECT id, brand, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, label, status, billing_address, created_at, customer_id FROM cards');
        $this->addSql('DROP TABLE cards');
        $this->addSql('CREATE TABLE cards (id VARCHAR(32) NOT NULL, brand VARCHAR(16) NOT NULL, first_six_digits VARCHAR(6) NOT NULL, last_four_digits VARCHAR(4) NOT NULL, holder_name VARCHAR(64) NOT NULL, holder_document VARCHAR(32) DEFAULT NULL, exp_month INTEGER NOT NULL, exp_year INTEGER NOT NULL, label VARCHAR(32) DEFAULT NULL, status VARCHAR(255) NOT NULL, billing_address CLOB DEFAULT NULL, created_at DATETIME NOT NULL, customer_id VARCHAR(32) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_4C258FD9395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO cards (id, brand, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, label, status, billing_address, created_at, customer_id) SELECT id, brand, first_six_digits, last_four_digits, holder_name, holder_document, exp_month, exp_year, label, status, billing_address, created_at, customer_id FROM __temp__cards');
        $this->addSql('DROP TABLE __temp__cards');
        $this->addSql('CREATE INDEX IDX_4C258FD9395C3F3 ON cards (customer_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__charges AS SELECT id, status, payment_method, amount, paid_amount, canceled_amount, metadata, created_at, updated_at, order_id, card_id, last_transaction_id FROM charges');
        $this->addSql('DROP TABLE charges');
        $this->addSql('CREATE TABLE charges (id VARCHAR(32) NOT NULL, status VARCHAR(16) NOT NULL, payment_method VARCHAR(24) NOT NULL, amount INTEGER NOT NULL, paid_amount INTEGER NOT NULL, canceled_amount INTEGER NOT NULL, metadata CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, order_id VARCHAR(32) NOT NULL, card_id VARCHAR(32) DEFAULT NULL, last_transaction_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_3AEF501A41C7C28B FOREIGN KEY (last_transaction_id) REFERENCES transactions (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3AEF501A8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3AEF501A4ACC9A20 FOREIGN KEY (card_id) REFERENCES cards (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO charges (id, status, payment_method, amount, paid_amount, canceled_amount, metadata, created_at, updated_at, order_id, card_id, last_transaction_id) SELECT id, status, payment_method, amount, paid_amount, canceled_amount, metadata, created_at, updated_at, order_id, card_id, last_transaction_id FROM __temp__charges');
        $this->addSql('DROP TABLE __temp__charges');
        $this->addSql('CREATE INDEX IDX_3AEF501A8D9F6D38 ON charges (order_id)');
        $this->addSql('CREATE INDEX IDX_3AEF501A4ACC9A20 ON charges (card_id)');
        $this->addSql('CREATE INDEX IDX_3AEF501A41C7C28B ON charges (last_transaction_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__orders AS SELECT id, code, name, amount, paid_amount, status, closed, metadata, paid_at, created_at, updated_at, customer_id FROM orders');
        $this->addSql('DROP TABLE orders');
        $this->addSql('CREATE TABLE orders (id VARCHAR(32) NOT NULL, code VARCHAR(52) DEFAULT NULL, name VARCHAR(120) DEFAULT NULL, amount INTEGER NOT NULL, paid_amount INTEGER NOT NULL, status VARCHAR(16) NOT NULL, closed BOOLEAN NOT NULL, metadata CLOB DEFAULT NULL, paid_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, customer_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_E52FFDEE9395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO orders (id, code, name, amount, paid_amount, status, closed, metadata, paid_at, created_at, updated_at, customer_id) SELECT id, code, name, amount, paid_amount, status, closed, metadata, paid_at, created_at, updated_at, customer_id FROM __temp__orders');
        $this->addSql('DROP TABLE __temp__orders');
        $this->addSql('CREATE INDEX IDX_E52FFDEE9395C3F3 ON orders (customer_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__transactions AS SELECT id, transaction_type, status, amount, success, installments, statement_descriptor, operation_type, acquirer_name, acquirer_tid, acquirer_nsu, acquirer_auth_code, acquirer_return_code, acquirer_message, gateway_response, qr_code, qr_code_url, expires_in, additional_information, line, url, due_at, instructions, created_at, updated_at, charge_id, card_id FROM transactions');
        $this->addSql('DROP TABLE transactions');
        $this->addSql('CREATE TABLE transactions (id VARCHAR(32) NOT NULL, transaction_type VARCHAR(24) NOT NULL, status VARCHAR(24) NOT NULL, amount INTEGER NOT NULL, success BOOLEAN NOT NULL, installments INTEGER NOT NULL, statement_descriptor VARCHAR(22) DEFAULT NULL, operation_type VARCHAR(24) DEFAULT NULL, acquirer_name VARCHAR(32) DEFAULT NULL, acquirer_tid VARCHAR(32) DEFAULT NULL, acquirer_nsu VARCHAR(32) DEFAULT NULL, acquirer_auth_code VARCHAR(32) DEFAULT NULL, acquirer_return_code VARCHAR(32) DEFAULT NULL, acquirer_message VARCHAR(255) DEFAULT NULL, gateway_response CLOB DEFAULT NULL, qr_code CLOB DEFAULT NULL, qr_code_url CLOB DEFAULT NULL, expires_in INTEGER DEFAULT NULL, additional_information CLOB DEFAULT NULL, line VARCHAR(60) DEFAULT NULL, url CLOB DEFAULT NULL, due_at DATETIME DEFAULT NULL, instructions VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, charge_id VARCHAR(32) NOT NULL, card_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_EAA81A4C55284914 FOREIGN KEY (charge_id) REFERENCES charges (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_EAA81A4C4ACC9A20 FOREIGN KEY (card_id) REFERENCES cards (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO transactions (id, transaction_type, status, amount, success, installments, statement_descriptor, operation_type, acquirer_name, acquirer_tid, acquirer_nsu, acquirer_auth_code, acquirer_return_code, acquirer_message, gateway_response, qr_code, qr_code_url, expires_in, additional_information, line, url, due_at, instructions, created_at, updated_at, charge_id, card_id) SELECT id, transaction_type, status, amount, success, installments, statement_descriptor, operation_type, acquirer_name, acquirer_tid, acquirer_nsu, acquirer_auth_code, acquirer_return_code, acquirer_message, gateway_response, qr_code, qr_code_url, expires_in, additional_information, line, url, due_at, instructions, created_at, updated_at, charge_id, card_id FROM __temp__transactions');
        $this->addSql('DROP TABLE __temp__transactions');
        $this->addSql('CREATE INDEX IDX_EAA81A4C55284914 ON transactions (charge_id)');
        $this->addSql('CREATE INDEX IDX_EAA81A4C4ACC9A20 ON transactions (card_id)');
    }
}
