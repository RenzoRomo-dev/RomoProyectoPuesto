REM Configura la consola en UTF-8, asigna título y posiciona el directorio de trabajo en la carpeta del script.
@echo off
chcp 65001 > nul
title Proyecto Puesto — Aplicacion de Escritorio (Java Swing + SQLite Offline)
cd /d "%~dp0"

REM Crea y oculta la carpeta .runtime para almacenar dependencias JAR y clases compiladas sin ensuciar el repositorio.
if not exist ".runtime\lib" mkdir ".runtime\lib"
if not exist ".runtime\classes" mkdir ".runtime\classes"
attrib +h ".runtime" > nul 2>&1

REM Descarga desde Maven Central los conectores JDBC (SQLite y PostgreSQL), jBCrypt, SLF4J y FlatLaf si no existen localmente.
if not exist ".runtime\lib\flatlaf.jar" (
    echo [0/2] Descargando conectores JDBC (SQLite, PostgreSQL Supabase, jBCrypt y FlatLaf) por primera vez...
    curl.exe -sL "https://repo1.maven.org/maven2/org/xerial/sqlite-jdbc/3.46.1.3/sqlite-jdbc-3.46.1.3.jar" -o ".runtime\lib\sqlite-jdbc.jar"
    curl.exe -sL "https://repo1.maven.org/maven2/org/slf4j/slf4j-api/2.0.16/slf4j-api-2.0.16.jar" -o ".runtime\lib\slf4j-api.jar"
    curl.exe -sL "https://repo1.maven.org/maven2/org/slf4j/slf4j-nop/2.0.16/slf4j-nop-2.0.16.jar" -o ".runtime\lib\slf4j-nop.jar"
    curl.exe -sL "https://repo1.maven.org/maven2/org/mindrot/jbcrypt/0.4/jbcrypt-0.4.jar" -o ".runtime\lib\jbcrypt.jar"
    curl.exe -sL "https://repo1.maven.org/maven2/org/postgresql/postgresql/42.7.4/postgresql-42.7.4.jar" -o ".runtime\lib\postgresql.jar"
    curl.exe -sL "https://repo1.maven.org/maven2/com/formdev/flatlaf/3.5.2/flatlaf-3.5.2.jar" -o ".runtime\lib\flatlaf.jar"
)

REM Compila todas las capas MVC (modelo, controlador, vista y Main.java) incluyendo los JAR de .runtime\lib en el classpath.
echo [1/2] Compilando arquitectura MVC (modelo, vista, controlador, Main.java)...
javac -encoding UTF-8 -cp ".runtime\lib\*" -d ".runtime\classes" modelo\*.java controlador\*.java vista\*.java Main.java
if errorlevel 1 (
    echo Error de compilacion.
    pause
    exit /b 1
)

REM Lanza la aplicación Swing en segundo plano con javaw usando las clases compiladas y los conectores descargados.
echo [2/2] Iniciando Aplicacion de Escritorio (conectada a SQLite local + Sync Render/Supabase)...
start "" javaw -cp ".runtime\classes;.runtime\lib\*" --enable-native-access=ALL-UNNAMED Main
