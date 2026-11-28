-- Copyright (C) 2026 Edgar Bustamante <ebustamantep@gmail.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.

CREATE TABLE llx_dogger_kitchen_order (
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_facture integer NOT NULL,
	order_ref varchar(64) NOT NULL,
	channel_type varchar(16) NOT NULL,
	channel_code varchar(16) NOT NULL,
	channel_label varchar(64) NOT NULL,
	delivery_json text DEFAULT NULL,
	items_json mediumtext NOT NULL,
	status tinyint DEFAULT 0 NOT NULL,
	fk_user_author integer DEFAULT NULL,
	fk_user_processed integer DEFAULT NULL,
	date_creation datetime NOT NULL,
	date_processed datetime DEFAULT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
