<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130133451 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE system_backup_files (
                path VARBINARY(1024) NOT NULL COMMENT '(DC2Type:system_backup_path)',
                size BIGINT NOT NULL,
                modified_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                backed_up_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                removed_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                INDEX IDX_system_backup_files_removed_at (removed_at),
                PRIMARY KEY(path)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE system_backups (
                id VARCHAR(36) NOT NULL COMMENT '(DC2Type:system_backup_id)',
                status VARCHAR(30) NOT NULL,
                started_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                finished_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                dump_path VARCHAR(512) DEFAULT NULL,
                dump_size BIGINT DEFAULT NULL,
                dump_checksum VARCHAR(64) DEFAULT NULL,
                secrets_path VARCHAR(512) DEFAULT NULL,
                files_copied INT DEFAULT 0 NOT NULL,
                files_unchanged INT DEFAULT 0 NOT NULL,
                files_removed INT DEFAULT 0 NOT NULL,
                files_failed INT DEFAULT 0 NOT NULL,
                error VARCHAR(1000) DEFAULT NULL,
                dump_purged_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                INDEX IDX_system_backups_started_at (started_at),
                INDEX IDX_system_backups_status (status),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE system_backup_files');
        $this->addSql('DROP TABLE system_backups');
    }
}
