<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261127121529 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE signature_envelope_evidences (
                id INT AUTO_INCREMENT NOT NULL,
                envelope_id VARCHAR(36) NOT NULL COMMENT '(DC2Type:signature_envelope_id)',
                signer_position INT DEFAULT NULL,
                type VARCHAR(20) NOT NULL,
                occurred_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                ip VARCHAR(45) DEFAULT NULL,
                user_agent VARCHAR(512) DEFAULT NULL,
                detail VARCHAR(255) DEFAULT NULL,
                INDEX idx_signature_envelope_evidence_envelope (envelope_id, occurred_at),
                INDEX IDX_6BC64C4E4706CB17 (envelope_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE signature_envelope_signers (
                id INT AUTO_INCREMENT NOT NULL,
                envelope_id VARCHAR(36) NOT NULL COMMENT '(DC2Type:signature_envelope_id)',
                position INT NOT NULL,
                status VARCHAR(10) NOT NULL,
                token_hash VARCHAR(64) DEFAULT NULL,
                notified_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                viewed_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                signed_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                signed_ip VARCHAR(45) DEFAULT NULL,
                signed_user_agent VARCHAR(512) DEFAULT NULL,
                signed_accept_language VARCHAR(255) DEFAULT NULL,
                acceptance_text_sha256 VARCHAR(64) DEFAULT NULL,
                seal VARCHAR(64) DEFAULT NULL,
                timestamp_sha256 VARCHAR(64) DEFAULT NULL,
                download_token_hash VARCHAR(64) DEFAULT NULL,
                signer_name VARCHAR(255) NOT NULL,
                signer_locale VARCHAR(255) NOT NULL COMMENT '(DC2Type:locale)',
                signer_email VARCHAR(255) DEFAULT NULL,
                signer_phone VARCHAR(64) DEFAULT NULL,
                signer_notification_channel VARCHAR(255) NOT NULL,
                otp_code_hash VARCHAR(64) DEFAULT NULL,
                otp_expires_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                otp_attempts SMALLINT DEFAULT NULL,
                otp_verified_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                UNIQUE INDEX uq_signature_envelope_signer_position (envelope_id, position),
                UNIQUE INDEX uq_signature_envelope_signer_token (token_hash),
                UNIQUE INDEX uq_signature_envelope_signer_download (download_token_hash),
                INDEX IDX_C2120DE64706CB17 (envelope_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE signature_envelopes (
                id VARCHAR(36) NOT NULL COMMENT '(DC2Type:signature_envelope_id)',
                audit_trail_seal VARCHAR(64) DEFAULT NULL,
                audit_trail_timestamp_sha256 VARCHAR(64) DEFAULT NULL,
                status VARCHAR(20) NOT NULL,
                account_id VARCHAR(36) DEFAULT NULL COMMENT '(DC2Type:account_id)',
                requested_by VARCHAR(36) DEFAULT NULL COMMENT '(DC2Type:user_id)',
                otp_required TINYINT(1) NOT NULL,
                expires_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                registered_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                updated_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                completed_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                cancelled_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                cancelled_by VARCHAR(36) DEFAULT NULL COMMENT '(DC2Type:user_id)',
                doc_sha256 VARCHAR(64) DEFAULT NULL,
                doc_size INT DEFAULT NULL,
                doc_filename VARCHAR(512) DEFAULT NULL,
                doc_path VARCHAR(2048) DEFAULT NULL,
                audit_trail_sha256 VARCHAR(64) DEFAULT NULL,
                audit_trail_size INT DEFAULT NULL,
                audit_trail_filename VARCHAR(512) DEFAULT NULL,
                audit_trail_path VARCHAR(2048) DEFAULT NULL,
                INDEX idx_signature_envelope_status_expires (status, expires_at),
                INDEX idx_signature_envelope_account (account_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                signature_envelope_evidences
            ADD
                CONSTRAINT FK_6BC64C4E4706CB17 FOREIGN KEY (envelope_id) REFERENCES signature_envelopes (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                signature_envelope_signers
            ADD
                CONSTRAINT FK_C2120DE64706CB17 FOREIGN KEY (envelope_id) REFERENCES signature_envelopes (id) ON DELETE CASCADE
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE signature_envelope_evidences DROP FOREIGN KEY FK_6BC64C4E4706CB17');
        $this->addSql('ALTER TABLE signature_envelope_signers DROP FOREIGN KEY FK_C2120DE64706CB17');
        $this->addSql('DROP TABLE signature_envelope_evidences');
        $this->addSql('DROP TABLE signature_envelope_signers');
        $this->addSql('DROP TABLE signature_envelopes');
    }
}
