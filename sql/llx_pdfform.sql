-- Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program. If not, see <https://www.gnu.org/licenses/>.
--
-- Tables of module PdfForm (pdfform). Played at every activation by
-- the Dolibarr activation engine: every statement must stay
-- idempotent (CREATE TABLE IF NOT EXISTS, no unguarded INSERT).

CREATE TABLE IF NOT EXISTS llx_pdfform_template (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer DEFAULT 1,
	ref varchar(64) NOT NULL,
	label varchar(255) NOT NULL,
	filename varchar(255),
	active tinyint DEFAULT 1,
	fk_categorie integer DEFAULT NULL,
	note text,
	fk_user_author integer,
	datec datetime,
	tms timestamp NULL DEFAULT NULL
) ENGINE=innodb;

-- Existing installs (activated before fk_categorie existed): MariaDB
-- accepts ADD COLUMN IF NOT EXISTS; on engines without it the statement
-- fails silently, as every _load_tables failure does.
ALTER TABLE llx_pdfform_template ADD COLUMN IF NOT EXISTS fk_categorie integer DEFAULT NULL;

CREATE TABLE IF NOT EXISTS llx_pdfform_fieldmap (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	fk_template integer NOT NULL,
	fieldname varchar(128) NOT NULL,
	fieldtype varchar(32),
	mapping_type varchar(8) NOT NULL DEFAULT 'free',
	tag varchar(64),
	free_value text,
	position integer DEFAULT 0,
	tms timestamp NULL DEFAULT NULL
) ENGINE=innodb;
