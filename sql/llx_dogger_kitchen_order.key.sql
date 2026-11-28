-- Copyright (C) 2026 Edgar Bustamante <ebustamantep@gmail.com>

ALTER TABLE llx_dogger_kitchen_order ADD INDEX idx_dogger_kitchen_order_status (entity, status, date_creation);
ALTER TABLE llx_dogger_kitchen_order ADD INDEX idx_dogger_kitchen_order_facture (entity, fk_facture);
