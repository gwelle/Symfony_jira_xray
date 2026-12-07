<?php

declare(strict_types=1);

namespace Doctrine\DBAL\Schema {
    if (!class_exists(Schema::class)) {
        class Schema
        {
        }
    }
}

namespace Doctrine\Migrations {
    if (!class_exists(AbstractMigration::class)) {
        abstract class AbstractMigration
        {
            protected function addSql(string $sql): void
            {
            }
        }
    }
}

namespace DoctrineMigrations {

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251106192052 extends \Doctrine\Migrations\AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(\Doctrine\DBAL\Schema\Schema $schema): void
    {
        // No-op: schema objects were already created in previous migrations.
    }

    public function down(\Doctrine\DBAL\Schema\Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('DROP SEQUENCE "account_id_seq" CASCADE');
        $this->addSql('DROP SEQUENCE activation_token_id_seq CASCADE');
        $this->addSql('DROP SEQUENCE last_activation_token_id_seq CASCADE');
        $this->addSql('ALTER TABLE activation_token DROP CONSTRAINT FK_B1B4826B9B6B5FBA');
        $this->addSql('ALTER TABLE last_activation_token DROP CONSTRAINT FK_978709879B6B5FBA');
        $this->addSql('DROP TABLE "account"');
        $this->addSql('DROP TABLE activation_token');
        $this->addSql('DROP TABLE last_activation_token');
    }
}
}
