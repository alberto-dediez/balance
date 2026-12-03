<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203112439 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace account.consultant boolean with account.type (AccountType), backfilling consultant accounts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE account ADD type VARCHAR(20) NOT NULL DEFAULT 'Standard'");
        $this->addSql("UPDATE account SET type = 'Consultant' WHERE consultant = 1");
        $this->addSql('ALTER TABLE account ALTER type DROP DEFAULT');
        $this->addSql('ALTER TABLE account DROP consultant');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account ADD consultant TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql("UPDATE account SET consultant = 1 WHERE type = 'Consultant'");
        $this->addSql('ALTER TABLE account ALTER consultant DROP DEFAULT');
        $this->addSql('ALTER TABLE account DROP type');
    }
}
