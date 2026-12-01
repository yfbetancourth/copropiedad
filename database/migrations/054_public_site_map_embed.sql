-- Mapa de Google Maps en la sección Ubicación del sitio público (campo location_map de PublicSiteService). Se guarda
-- solo la dirección validada de «Insertar un mapa» (https://www.google.com/maps/embed?pb=…), nunca el HTML pegado;
-- esas direcciones suelen medir entre 300 y 700 caracteres, así que el contenido de los textos admite hasta 1000.
-- Compatible con MariaDB y MySQL 8; se puede aplicar más de una vez.

ALTER TABLE public_site_texts
    MODIFY COLUMN content VARCHAR(1000) NOT NULL;
