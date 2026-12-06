<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206192903 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE api_keys (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, "key" VARCHAR(80) NOT NULL, label VARCHAR(120) NOT NULL, active BOOLEAN NOT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9579321F8A90ABA9 ON api_keys ("key")');
        $this->addSql('CREATE TABLE cards (id VARCHAR(32) NOT NULL, brand VARCHAR(16) NOT NULL, first_six_digits VARCHAR(6) NOT NULL, last_four_digits VARCHAR(4) NOT NULL, holder_name VARCHAR(64) NOT NULL, holder_document VARCHAR(32) DEFAULT NULL, exp_month INTEGER NOT NULL, exp_year INTEGER NOT NULL, label VARCHAR(32) DEFAULT NULL, status VARCHAR(255) NOT NULL, billing_address CLOB DEFAULT NULL, created_at DATETIME NOT NULL, customer_id VARCHAR(32) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_4C258FD9395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_4C258FD9395C3F3 ON cards (customer_id)');
        $this->addSql('CREATE TABLE charges (id VARCHAR(32) NOT NULL, status VARCHAR(16) NOT NULL, payment_method VARCHAR(24) NOT NULL, amount INTEGER NOT NULL, paid_amount INTEGER NOT NULL, canceled_amount INTEGER NOT NULL, metadata CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, order_id VARCHAR(32) NOT NULL, card_id VARCHAR(32) DEFAULT NULL, last_transaction_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_3AEF501A8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3AEF501A4ACC9A20 FOREIGN KEY (card_id) REFERENCES cards (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3AEF501A41C7C28B FOREIGN KEY (last_transaction_id) REFERENCES transactions (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_3AEF501A8D9F6D38 ON charges (order_id)');
        $this->addSql('CREATE INDEX IDX_3AEF501A4ACC9A20 ON charges (card_id)');
        $this->addSql('CREATE INDEX IDX_3AEF501A41C7C28B ON charges (last_transaction_id)');
        $this->addSql('CREATE TABLE customers (id VARCHAR(32) NOT NULL, name VARCHAR(64) NOT NULL, email VARCHAR(64) DEFAULT NULL, type VARCHAR(16) DEFAULT NULL, document VARCHAR(32) DEFAULT NULL, document_type VARCHAR(16) DEFAULT NULL, code VARCHAR(52) DEFAULT NULL, address CLOB DEFAULT NULL, phones CLOB DEFAULT NULL, metadata CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE order_items (id VARCHAR(32) NOT NULL, code VARCHAR(52) DEFAULT NULL, description VARCHAR(255) DEFAULT NULL, amount INTEGER NOT NULL, quantity INTEGER NOT NULL, created_at DATETIME NOT NULL, order_id VARCHAR(32) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_62809DB08D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_62809DB08D9F6D38 ON order_items (order_id)');
        $this->addSql('CREATE TABLE orders (id VARCHAR(32) NOT NULL, code VARCHAR(52) DEFAULT NULL, name VARCHAR(120) DEFAULT NULL, amount INTEGER NOT NULL, paid_amount INTEGER NOT NULL, status VARCHAR(16) NOT NULL, closed BOOLEAN NOT NULL, metadata CLOB DEFAULT NULL, paid_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, customer_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_E52FFDEE9395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_E52FFDEE9395C3F3 ON orders (customer_id)');
        $this->addSql('CREATE TABLE transactions (id VARCHAR(32) NOT NULL, transaction_type VARCHAR(24) NOT NULL, status VARCHAR(24) NOT NULL, amount INTEGER NOT NULL, success BOOLEAN NOT NULL, installments INTEGER NOT NULL, statement_descriptor VARCHAR(22) DEFAULT NULL, operation_type VARCHAR(24) DEFAULT NULL, acquirer_name VARCHAR(32) DEFAULT NULL, acquirer_tid VARCHAR(32) DEFAULT NULL, acquirer_nsu VARCHAR(32) DEFAULT NULL, acquirer_auth_code VARCHAR(32) DEFAULT NULL, acquirer_return_code VARCHAR(32) DEFAULT NULL, acquirer_message VARCHAR(255) DEFAULT NULL, gateway_response CLOB DEFAULT NULL, qr_code CLOB DEFAULT NULL, qr_code_url CLOB DEFAULT NULL, expires_in INTEGER DEFAULT NULL, additional_information CLOB DEFAULT NULL, line VARCHAR(60) DEFAULT NULL, url CLOB DEFAULT NULL, due_at DATETIME DEFAULT NULL, instructions VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, charge_id VARCHAR(32) NOT NULL, card_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_EAA81A4C55284914 FOREIGN KEY (charge_id) REFERENCES charges (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_EAA81A4C4ACC9A20 FOREIGN KEY (card_id) REFERENCES cards (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_EAA81A4C55284914 ON transactions (charge_id)');
        $this->addSql('CREATE INDEX IDX_EAA81A4C4ACC9A20 ON transactions (card_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE api_keys');
        $this->addSql('DROP TABLE cards');
        $this->addSql('DROP TABLE charges');
        $this->addSql('DROP TABLE customers');
        $this->addSql('DROP TABLE order_items');
        $this->addSql('DROP TABLE orders');
        $this->addSql('DROP TABLE transactions');
    }
}
