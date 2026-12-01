<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201131428 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE client (id INT AUTO_INCREMENT NOT NULL, pseudo VARCHAR(50) NOT NULL, prenom VARCHAR(50) DEFAULT NULL, email VARCHAR(100) NOT NULL, telephone VARCHAR(50) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, date_heure_resa DATETIME NOT NULL, nb_place INT NOT NULL, is_enregistree TINYINT NOT NULL, is_confirmee TINYINT NOT NULL, is_prete TINYINT NOT NULL, is_terminee TINYINT NOT NULL, is_en_attente TINYINT NOT NULL, is_annulee TINYINT NOT NULL, created_at DATETIME NOT NULL, client_id INT NOT NULL, table_resto_id INT DEFAULT NULL, utilisateur_id INT DEFAULT NULL, INDEX idx_reservation_date (date_heure_resa), INDEX IDX_42C8495519EB6921 (client_id), INDEX IDX_42C84955B9C5C601 (table_resto_id), INDEX IDX_42C84955FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE table_resto (id INT AUTO_INCREMENT NOT NULL, numero VARCHAR(50) NOT NULL, emplacement VARCHAR(50) NOT NULL, nb_place INT NOT NULL, serveur_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_85DD98C9F55AE19E (numero), INDEX IDX_85DD98C9B8F06499 (serveur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE utilisateur (id INT AUTO_INCREMENT NOT NULL, prenom VARCHAR(50) NOT NULL, nom VARCHAR(50) NOT NULL, telephone VARCHAR(50) DEFAULT NULL, email VARCHAR(100) DEFAULT NULL, is_gerant TINYINT NOT NULL, is_chef TINYINT NOT NULL, username VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_1D1C63B3F85E0677 (username), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495519EB6921 FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955B9C5C601 FOREIGN KEY (table_resto_id) REFERENCES table_resto (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE table_resto ADD CONSTRAINT FK_85DD98C9B8F06499 FOREIGN KEY (serveur_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495519EB6921');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955B9C5C601');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955FB88E14F');
        $this->addSql('ALTER TABLE table_resto DROP FOREIGN KEY FK_85DD98C9B8F06499');
        $this->addSql('DROP TABLE client');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE table_resto');
        $this->addSql('DROP TABLE utilisateur');
    }
}
