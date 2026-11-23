-- Copyright (C) 2026 Edgar Bustamante <ebustamantep@gmail.com>

ALTER TABLE llx_dogger_modifier ADD UNIQUE INDEX uk_dogger_modifier_code (entity, code);
ALTER TABLE llx_dogger_modifier ADD INDEX idx_dogger_modifier_cat (entity, fk_categorie, active);
