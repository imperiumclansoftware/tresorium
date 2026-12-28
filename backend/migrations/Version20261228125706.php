<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les deux derniers index sont en SQL pur : `migrations:diff` ne les voit pas.
 */
final class Version20261228125706 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collection du foyer : comptes, objets, séries, rangements, prêts, photos, clés des sources';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        $this->addSql('CREATE TABLE app_user (id UUID NOT NULL, roles JSON NOT NULL, password VARCHAR(255) DEFAULT NULL, email VARCHAR(180) NOT NULL, display_name VARCHAR(40) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9D5499347 ON app_user (display_name)');
        $this->addSql('CREATE TABLE item (id UUID NOT NULL, status VARCHAR(10) NOT NULL, title VARCHAR(300) NOT NULL, title_key VARCHAR(300) NOT NULL, volume SMALLINT DEFAULT NULL, creators VARCHAR(300) NOT NULL, publisher VARCHAR(150) NOT NULL, year SMALLINT DEFAULT NULL, barcode VARCHAR(13) DEFAULT NULL, reference VARCHAR(60) NOT NULL, description TEXT NOT NULL, condition VARCHAR(20) DEFAULT NULL, quantity SMALLINT NOT NULL, price_cents INT DEFAULT NULL, value_cents INT DEFAULT NULL, purchased_on DATE DEFAULT NULL, notes TEXT NOT NULL, details JSONB NOT NULL, search_text TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, kind VARCHAR(20) NOT NULL, series_id UUID DEFAULT NULL, location_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX item_kind_status ON item (kind, status)');
        $this->addSql('CREATE INDEX item_barcode ON item (barcode)');
        $this->addSql('CREATE INDEX IDX_1F1B251E5278319C ON item (series_id)');
        $this->addSql('CREATE INDEX IDX_1F1B251E64D218E ON item (location_id)');
        $this->addSql('CREATE TABLE loan (id UUID NOT NULL, returned_on DATE DEFAULT NULL, borrower VARCHAR(80) NOT NULL, lent_on DATE NOT NULL, due_on DATE DEFAULT NULL, item_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_C5D30D03126F525E ON loan (item_id)');
        $this->addSql('CREATE TABLE location (id UUID NOT NULL, room VARCHAR(60) NOT NULL, name VARCHAR(60) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX location_room_name ON location (room, name)');
        $this->addSql('CREATE TABLE photo (id UUID NOT NULL, fetched_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, position SMALLINT NOT NULL, source_url VARCHAR(500) DEFAULT NULL, item_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX photo_item_position ON photo (item_id, position)');
        $this->addSql('CREATE INDEX IDX_14B78418126F525E ON photo (item_id)');
        $this->addSql('CREATE TABLE series (id UUID NOT NULL, name_key VARCHAR(200) NOT NULL, total SMALLINT DEFAULT NULL, kind VARCHAR(20) NOT NULL, name VARCHAR(200) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX series_kind_key ON series (kind, name_key)');
        $this->addSql('CREATE TABLE source_key (name VARCHAR(40) NOT NULL, ciphertext TEXT NOT NULL, PRIMARY KEY (name))');
        $this->addSql('ALTER TABLE item ADD CONSTRAINT FK_1F1B251E5278319C FOREIGN KEY (series_id) REFERENCES series (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE item ADD CONSTRAINT FK_1F1B251E64D218E FOREIGN KEY (location_id) REFERENCES location (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03126F525E FOREIGN KEY (item_id) REFERENCES item (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE photo ADD CONSTRAINT FK_14B78418126F525E FOREIGN KEY (item_id) REFERENCES item (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX item_search_trgm ON item USING gin (search_text gin_trgm_ops)');
        // Un seul prêt en cours par objet, même si deux personnes le prêtent au même moment.
        $this->addSql('CREATE UNIQUE INDEX loan_open_item ON loan (item_id) WHERE returned_on IS NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE item DROP CONSTRAINT FK_1F1B251E5278319C');
        $this->addSql('ALTER TABLE item DROP CONSTRAINT FK_1F1B251E64D218E');
        $this->addSql('ALTER TABLE loan DROP CONSTRAINT FK_C5D30D03126F525E');
        $this->addSql('ALTER TABLE photo DROP CONSTRAINT FK_14B78418126F525E');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE item');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE location');
        $this->addSql('DROP TABLE photo');
        $this->addSql('DROP TABLE series');
        $this->addSql('DROP TABLE source_key');
    }
}
