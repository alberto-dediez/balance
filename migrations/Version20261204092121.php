<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204092121 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE system_backup_failures (
                id INT AUTO_INCREMENT NOT NULL,
                system_backup_id VARCHAR(36) NOT NULL COMMENT '(DC2Type:system_backup_id)',
                position INT NOT NULL,
                subject VARCHAR(1024) NOT NULL,
                message VARCHAR(1000) NOT NULL,
                INDEX IDX_system_backup_failures_backup (system_backup_id, position),
                INDEX IDX_6AAC376990626FF4 (system_backup_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                system_backup_failures
            ADD
                CONSTRAINT FK_6AAC376990626FF4 FOREIGN KEY (system_backup_id) REFERENCES system_backups (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                system_backups
            ADD
                storage_driver VARCHAR(20) DEFAULT NULL,
            ADD
                storage_location VARCHAR(512) DEFAULT NULL,
            ADD
                dumps_purged INT DEFAULT 0 NOT NULL,
            ADD
                files_purged INT DEFAULT 0 NOT NULL
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE system_backup_failures DROP FOREIGN KEY FK_6AAC376990626FF4');
        $this->addSql('DROP TABLE system_backup_failures');
        $this->addSql(<<<'SQL'
            ALTER TABLE
                system_backups
            DROP
                storage_driver,
            DROP
                storage_location,
            DROP
                dumps_purged,
            DROP
                files_purged
        SQL);
    }
}
