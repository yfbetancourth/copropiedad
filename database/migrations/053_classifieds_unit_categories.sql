-- Clasificados: el tipo de inmueble pasa a ser una categoría de la caracterización del conjunto (property_units.category:
-- Apartamento, Casa, Parqueadero, Bodega…) en lugar de una lista fija, y se retira «barrio o sector» (todos los
-- inmuebles están en el mismo conjunto). La página pública agrupa los clasificados por esa categoría.
--   property_type = nombre de la categoría tal como está en la caracterización al publicar (copia, no referencia: si
--                   la caracterización cambia, el clasificado conserva lo que el residente eligió).
-- Los valores anteriores se traducen a las categorías equivalentes. Compatible con MariaDB y MySQL 8; aplicar una vez.

ALTER TABLE property_classifieds
    MODIFY COLUMN property_type VARCHAR(80) NOT NULL;

UPDATE property_classifieds
SET property_type = CASE property_type
        WHEN 'house' THEN 'Casa'
        WHEN 'apartment' THEN 'Apartamento'
        WHEN 'commercial' THEN 'Inmueble comercial'
        WHEN 'other' THEN 'Otro'
        ELSE property_type
    END;

ALTER TABLE property_classifieds
    DROP COLUMN location;
