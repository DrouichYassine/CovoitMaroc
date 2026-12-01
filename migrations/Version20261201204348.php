<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201204348 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE trip_request (id INT AUTO_INCREMENT NOT NULL, departure_meeting_point VARCHAR(180) DEFAULT NULL, arrival_meeting_point VARCHAR(180) DEFAULT NULL, desired_departure_at DATETIME NOT NULL, seats_requested INT NOT NULL, max_price_mad INT DEFAULT NULL, notes LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, accepted_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, passenger_id INT NOT NULL, departure_city_id INT NOT NULL, arrival_city_id INT NOT NULL, accepted_by_driver_id INT DEFAULT NULL, created_trip_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_D7BCA32E3D63C48 (created_trip_id), INDEX idx_trip_request_status_date (status, desired_departure_at), INDEX IDX_D7BCA324502E565 (passenger_id), INDEX IDX_D7BCA32918B251E (departure_city_id), INDEX IDX_D7BCA324067ACA7 (arrival_city_id), INDEX IDX_D7BCA327F3260B9 (accepted_by_driver_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE trip_request ADD CONSTRAINT FK_D7BCA324502E565 FOREIGN KEY (passenger_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trip_request ADD CONSTRAINT FK_D7BCA32918B251E FOREIGN KEY (departure_city_id) REFERENCES city (id)');
        $this->addSql('ALTER TABLE trip_request ADD CONSTRAINT FK_D7BCA324067ACA7 FOREIGN KEY (arrival_city_id) REFERENCES city (id)');
        $this->addSql('ALTER TABLE trip_request ADD CONSTRAINT FK_D7BCA327F3260B9 FOREIGN KEY (accepted_by_driver_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE trip_request ADD CONSTRAINT FK_D7BCA32E3D63C48 FOREIGN KEY (created_trip_id) REFERENCES trip (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE trip_request DROP FOREIGN KEY FK_D7BCA324502E565');
        $this->addSql('ALTER TABLE trip_request DROP FOREIGN KEY FK_D7BCA32918B251E');
        $this->addSql('ALTER TABLE trip_request DROP FOREIGN KEY FK_D7BCA324067ACA7');
        $this->addSql('ALTER TABLE trip_request DROP FOREIGN KEY FK_D7BCA327F3260B9');
        $this->addSql('ALTER TABLE trip_request DROP FOREIGN KEY FK_D7BCA32E3D63C48');
        $this->addSql('DROP TABLE trip_request');
    }
}
