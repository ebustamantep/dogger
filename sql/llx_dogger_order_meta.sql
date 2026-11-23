-- Copyright (C) 2026 Edgar Bustamante <ebustamantep@gmail.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.

CREATE TABLE llx_dogger_order_meta (
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_facture integer NOT NULL,
	channel_type varchar(16) NOT NULL,
	channel_code varchar(16) NOT NULL,
	channel_label varchar(64) NOT NULL,
	customer_name varchar(128) DEFAULT NULL,
	customer_phone varchar(64) DEFAULT NULL,
	delivery_address text DEFAULT NULL,
	delivery_driver varchar(128) DEFAULT NULL,
	delivery_notes varchar(255) DEFAULT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
