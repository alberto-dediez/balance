<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203161833 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace account.distributor boolean with account.type = Distributor, backfilling distributor accounts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE account SET type = 'Distributor' WHERE distributor = 1");
        $this->addSql('ALTER TABLE account DROP distributor');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account ADD distributor TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql("UPDATE account SET distributor = 1, type = 'Standard' WHERE type = 'Distributor'");
        $this->addSql('ALTER TABLE account ALTER distributor DROP DEFAULT');
    }
}
