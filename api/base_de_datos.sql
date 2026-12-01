
DROP DATABASE IF EXISTS `pañol`;

CREATE DATABASE IF NOT EXISTS `pañol`
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE `pañol`;

CREATE TABLE Ubicacion (
    Id_ubicacion INT PRIMARY KEY,
    Nombre_panel VARCHAR(50) NOT NULL,
    Descripcion VARCHAR(100)
);

CREATE TABLE Herramientas (
    Id_herramienta INT PRIMARY KEY,
    Id_ubicacion INT,
    Categoria VARCHAR(50),
    Consumible BOOLEAN,
    Nombre_herramienta VARCHAR(100) NOT NULL,
    Cantidad_disponible INT,
    Cantidad_total INT,
    Stock_minimo INT,
    Es_individual BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (Id_ubicacion) REFERENCES Ubicacion(Id_ubicacion)
);

CREATE TABLE Profesor (
    Id_profesor INT PRIMARY KEY,
    Apellido VARCHAR(50) NOT NULL,
    Nombre VARCHAR(50) NOT NULL
);

CREATE TABLE Usuario (
    DNI_usuario VARCHAR(15) PRIMARY KEY,
    Apellido VARCHAR(50) NOT NULL,
    Nombre VARCHAR(50) NOT NULL,
    Telefono VARCHAR(20),
    Turno VARCHAR(20),
    Password_hash VARCHAR(255) NOT NULL,
    Rol VARCHAR(20) NOT NULL DEFAULT 'panolero'
);

CREATE TABLE Ejemplar_Individual (
    Id_ejemplar INT PRIMARY KEY,
    Id_herramienta INT,
    Modelo VARCHAR(100),
    Estado_actual VARCHAR(30),
    Marca VARCHAR(50),
    FOREIGN KEY (Id_herramienta) REFERENCES Herramientas(Id_herramienta)
);

CREATE TABLE Movimiento_stock (
    Id_movimiento INT PRIMARY KEY,
    Id_herramienta INT,
    DNI_usuario VARCHAR(15),
    Fecha_hora DATETIME,
    Motivo VARCHAR(150),
    Tipo_movimiento VARCHAR(30),
    Cantidad INT,
    FOREIGN KEY (Id_herramienta) REFERENCES Herramientas(Id_herramienta),
    FOREIGN KEY (DNI_usuario) REFERENCES Usuario(DNI_usuario)
);

CREATE TABLE Prestamo (
    Id_prestamo INT PRIMARY KEY,
    DNI_usuario VARCHAR(15),
    Id_profesor INT,
    Fecha_limite_devolucion DATETIME,
    Fecha_hora_prestamo DATETIME,
    Estado_prestamo VARCHAR(30),
    FOREIGN KEY (DNI_usuario) REFERENCES Usuario(DNI_usuario),
    FOREIGN KEY (Id_profesor) REFERENCES Profesor(Id_profesor)
);

CREATE TABLE Detalle_prestamo (
    Id_detalle_prestamo INT PRIMARY KEY,
    Id_prestamo INT,
    Id_ejemplar INT NULL,
    Id_herramienta INT NULL,
    Observaciones VARCHAR(255),
    Cantidad_devuelta INT,
    Estado_devolucion VARCHAR(30),
    Fecha_hora_devolucion DATETIME,
    Cantidad_prestada INT,
    FOREIGN KEY (Id_prestamo) REFERENCES Prestamo(Id_prestamo),
    FOREIGN KEY (Id_ejemplar) REFERENCES Ejemplar_Individual(Id_ejemplar),
    FOREIGN KEY (Id_herramienta) REFERENCES Herramientas(Id_herramienta),
    CHECK ((Id_ejemplar IS NOT NULL AND Id_herramienta IS NULL) OR (Id_ejemplar IS NULL AND Id_herramienta IS NOT NULL))
);


INSERT INTO Ubicacion
(Id_ubicacion, Nombre_panel, Descripcion)
VALUES
(1, 'Panel 1', 'Alicates y pinzas'),
(2, 'Panel 2', 'Destornilladores, llaves y limas'),
(3, 'Panel 3', 'Escuadras'),
(4, 'Panel 4', 'Soldadoras, amoladoras y guantes');

INSERT INTO Herramientas
(Id_herramienta, Id_ubicacion, Categoria, Consumible, Nombre_herramienta, Cantidad_disponible, Cantidad_total, Stock_minimo, Es_individual)
VALUES
(1, 1, 'Manuales',    FALSE, 'Alicate',        20, 20, 5, FALSE),
(2, 1, 'Manuales',    FALSE, 'Pinza',          15, 15, 4, FALSE),
(3, 2, 'Manuales',    FALSE, 'Destornillador', 25, 25, 6, FALSE),
(4, 2, 'Manuales',    FALSE, 'Llave',          10, 10, 3, FALSE),
(5, 2, 'Manuales',    FALSE, 'Lima',           18, 18, 5, FALSE),
(6, 3, 'Medición',    FALSE, 'Escuadra',       12, 12, 4, FALSE),
(7, 4, 'Eléctricas',  FALSE, 'Soldadora',       3,  3, 2, TRUE),
(8, 4, 'Eléctricas',  FALSE, 'Amoladora',       3,  3, 2, TRUE),
(9, 4, 'Consumibles', TRUE,  'Guantes (par)',  40, 40, 15, FALSE);

INSERT INTO Profesor
(Id_profesor, Apellido, Nombre)
VALUES
(1, 'García', 'Marcela'),
(2, 'Pérez', 'Julián'),
(3, 'Rossi', 'Carlos');

INSERT INTO Usuario
(DNI_usuario, Apellido, Nombre, Telefono, Turno, Password_hash, Rol)
VALUES
('admin', 'Administración', 'Cuenta', NULL, 'Administración', '$2y$12$o1z.Hh50lB52CTmZERDXQOF0N1Sb4NoGgDtxgMSZqbqbhqDQwzm8S', 'admin'),
('27485743', 'Costa', 'Natalia', NULL, 'Mañana', '$2y$12$AzIXqqP6dKKaUSOJdtGWUOMqXwOPitR/VZ2VQuJvxNVpeiYfEpQBG', 'panolero');

INSERT INTO Ejemplar_Individual
(Id_ejemplar, Id_herramienta, Modelo, Estado_actual, Marca)
VALUES
(1, 7, 'Soldadora #1', 'Disponible', 'Sin especificar'),
(2, 7, 'Soldadora #2', 'Disponible', 'Sin especificar'),
(3, 7, 'Soldadora #3', 'Disponible', 'Sin especificar'),
(4, 8, 'Amoladora #1', 'Disponible', 'Sin especificar'),
(5, 8, 'Amoladora #2', 'Disponible', 'Sin especificar'),
(6, 8, 'Amoladora #3', 'Disponible', 'Sin especificar');
