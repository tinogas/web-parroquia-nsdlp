-- Tono azul de la página: los eventos que guardan el azul anterior (#1e4d8b)
-- pasan al nuevo (#002A80). Los de otro color no se tocan.
-- Se puede repetir sin problema.

UPDATE eventos SET color = '#002A80' WHERE color = '#1e4d8b';
