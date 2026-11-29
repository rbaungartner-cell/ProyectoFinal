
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
    Turno VARCHAR(20)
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
    Id_ejemplar INT,
    Observaciones VARCHAR(255),
    Cantidad_devuelta INT,
    Estado_devolucion VARCHAR(30),
    Fecha_hora_devolucion DATETIME,
    Cantidad_prestada INT,
    FOREIGN KEY (Id_prestamo) REFERENCES Prestamo(Id_prestamo),
    FOREIGN KEY (Id_ejemplar) REFERENCES Ejemplar_Individual(Id_ejemplar)
);

-- ---------------------------------------------------------------
-- DATOS INICIALES (según el cuestionario a Natalia, encargada del pañol)
-- Prestamo, Detalle_prestamo y Movimiento_stock arrancan vacías.
-- ---------------------------------------------------------------

INSERT INTO Ubicacion
(Id_ubicacion, Nombre_panel, Descripcion)
VALUES
(1, 'Panel 1', 'Alicates y pinzas'),
(2, 'Panel 2', 'Destornilladores, llaves y limas'),
(3, 'Panel 3', 'Escuadras'),
(4, 'Panel 4', 'Soldadoras, amoladoras y guantes');

-- Categorías: Manuales, Medición, Eléctricas y Consumibles.
-- Las cantidades son un punto de partida: se ajustan desde el sistema.
INSERT INTO Herramientas
(Id_herramienta, Id_ubicacion, Categoria, Consumible, Nombre_herramienta, Cantidad_disponible, Cantidad_total, Stock_minimo)
VALUES
(1, 1, 'Manuales',    FALSE, 'Alicate',        20, 20, 5),
(2, 1, 'Manuales',    FALSE, 'Pinza',          15, 15, 4),
(3, 2, 'Manuales',    FALSE, 'Destornillador', 25, 25, 6),
(4, 2, 'Manuales',    FALSE, 'Llave',          10, 10, 3),
(5, 2, 'Manuales',    FALSE, 'Lima',           18, 18, 5),
(6, 3, 'Medición',    FALSE, 'Escuadra',       12, 12, 4),
(7, 4, 'Eléctricas',  FALSE, 'Soldadora',       3,  3, 2),
(8, 4, 'Eléctricas',  FALSE, 'Amoladora',       3,  3, 2),
(9, 4, 'Consumibles', TRUE,  'Guantes (par)',  40, 40, 15);

INSERT INTO Profesor
(Id_profesor, Apellido, Nombre)
VALUES
(1, 'García', 'Marcela'),
(2, 'Pérez', 'Julián'),
(3, 'Rossi', 'Carlos');

-- Solo dos usuarios: la cuenta de administración y la pañolera.
-- Administración entra con el usuario "admin" (la clave está en api/config.php).
-- Los pañoleros entran con su DNI como usuario y como contraseña.
-- (El DNI de Natalia es un dato de prueba: se corrige desde Administración.)
INSERT INTO Usuario
(DNI_usuario, Apellido, Nombre, Telefono, Turno)
VALUES
('admin',    'Administración', 'Cuenta', NULL, 'Administración'),
('27485743', 'Costa', 'Natalia', NULL, 'Mañana');

-- Equipos que se identifican uno por uno (eléctricos): Modelo guarda el nombre del equipo.
-- El resto de las herramientas tiene una sola fila "general" (Modelo NULL) que representa a todas las unidades.
INSERT INTO Ejemplar_Individual
(Id_ejemplar, Id_herramienta, Modelo, Estado_actual, Marca)
VALUES
(1,  1, NULL, 'Disponible', NULL),
(2,  2, NULL, 'Disponible', NULL),
(3,  3, NULL, 'Disponible', NULL),
(4,  4, NULL, 'Disponible', NULL),
(5,  5, NULL, 'Disponible', NULL),
(6,  6, NULL, 'Disponible', NULL),
(7,  7, 'Soldadora #1', 'Disponible', NULL),
(8,  7, 'Soldadora #2', 'Disponible', NULL),
(9,  7, 'Soldadora #3', 'Disponible', NULL),
(10, 8, 'Amoladora #1', 'Disponible', NULL),
(11, 8, 'Amoladora #2', 'Disponible', NULL),
(12, 8, 'Amoladora #3', 'Disponible', NULL),
(13, 9, NULL, 'Disponible', NULL);
