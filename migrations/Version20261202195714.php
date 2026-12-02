<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202195714 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE observation (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, observed_at DATE NOT NULL, value DOUBLE PRECISION NOT NULL, variable_id INTEGER NOT NULL, CONSTRAINT FK_C576DBE0F3037E8E FOREIGN KEY (variable_id) REFERENCES variable (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_OBSERVATION_VARIABLE_DATE ON observation (variable_id, observed_at)');
        $this->addSql('CREATE INDEX IDX_C576DBE0F3037E8E ON observation (variable_id)');
        $this->addSql('CREATE TABLE variable (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(100) NOT NULL, unit VARCHAR(30) DEFAULT NULL, user_id INTEGER NOT NULL, CONSTRAINT FK_CC4D878DA76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_CC4D878DA76ED395 ON variable (user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE observation');
        $this->addSql('DROP TABLE variable');
    }
}
