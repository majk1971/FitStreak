<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209023110 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE body_measurement (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, measured_at DATE NOT NULL, weight DOUBLE PRECISION NOT NULL, waist DOUBLE PRECISION DEFAULT NULL, thigh DOUBLE PRECISION DEFAULT NULL, arm DOUBLE PRECISION DEFAULT NULL, chest DOUBLE PRECISION DEFAULT NULL, user_id INTEGER NOT NULL, CONSTRAINT FK_E574BF11A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_BODY_MEASUREMENT_USER_DATE ON body_measurement (user_id, measured_at)');
        $this->addSql('CREATE INDEX IDX_E574BF11A76ED395 ON body_measurement (user_id)');
        $this->addSql('CREATE TABLE meal (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, eaten_at DATE NOT NULL, name VARCHAR(100) NOT NULL, kcal DOUBLE PRECISION NOT NULL, protein DOUBLE PRECISION DEFAULT NULL, carbs DOUBLE PRECISION DEFAULT NULL, fat DOUBLE PRECISION DEFAULT NULL, user_id INTEGER NOT NULL, CONSTRAINT FK_9EF68E9CA76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_MEAL_USER_DATE ON meal (user_id, eaten_at)');
        $this->addSql('CREATE INDEX IDX_9EF68E9CA76ED395 ON meal (user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE body_measurement');
        $this->addSql('DROP TABLE meal');
    }
}
