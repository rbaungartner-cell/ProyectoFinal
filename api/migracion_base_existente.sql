USE `pañol`;

ALTER TABLE Herramientas
ADD COLUMN Es_individual BOOLEAN NOT NULL DEFAULT FALSE;

UPDATE Herramientas
SET Es_individual = TRUE
WHERE Nombre_herramienta IN ('Soldadora', 'Taladro', 'Amoladora');

UPDATE Ejemplar_Individual e
JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta
SET e.Marca = 'Sin especificar'
WHERE h.Es_individual = TRUE AND (e.Marca IS NULL OR e.Marca = '');

ALTER TABLE Usuario
ADD COLUMN Password_hash VARCHAR(255) NOT NULL DEFAULT '',
ADD COLUMN Rol VARCHAR(20) NOT NULL DEFAULT 'panolero';

UPDATE Usuario SET Password_hash = '$2y$12$PlrHLZYEPuXvkaMToO9eKuP5GDJDiEkISAxlQ.H7HaAbKIi1WC95S' WHERE Password_hash = '';

UPDATE Usuario
SET Rol = 'admin'
WHERE DNI_usuario = 'admin';

ALTER TABLE Detalle_prestamo
MODIFY Id_ejemplar INT NULL,
ADD COLUMN Id_herramienta INT NULL;

UPDATE Detalle_prestamo d
JOIN Ejemplar_Individual e ON e.Id_ejemplar = d.Id_ejemplar
JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta
SET d.Id_herramienta = e.Id_herramienta,
    d.Id_ejemplar = NULL
WHERE h.Es_individual = FALSE;

DELETE e FROM Ejemplar_Individual e
JOIN Herramientas h ON h.Id_herramienta = e.Id_herramienta
WHERE h.Es_individual = FALSE;

ALTER TABLE Detalle_prestamo
ADD CONSTRAINT fk_detalle_herramienta
FOREIGN KEY (Id_herramienta) REFERENCES Herramientas(Id_herramienta);

UPDATE Herramientas h
SET h.Cantidad_disponible = (
    SELECT COUNT(*) FROM Ejemplar_Individual e
    WHERE e.Id_herramienta = h.Id_herramienta
      AND e.Estado_actual = 'Disponible'
)
WHERE h.Es_individual = TRUE;

UPDATE Herramientas h
SET h.Cantidad_total = (
    SELECT COUNT(*) FROM Ejemplar_Individual e
    WHERE e.Id_herramienta = h.Id_herramienta
      AND e.Estado_actual <> 'Dada de baja'
)
WHERE h.Es_individual = TRUE;

UPDATE Usuario SET Password_hash = '$2y$12$PlrHLZYEPuXvkaMToO9eKuP5GDJDiEkISAxlQ.H7HaAbKIi1WC95S' WHERE DNI_usuario <> 'admin';
