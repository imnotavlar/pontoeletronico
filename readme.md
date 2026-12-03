# Sistema de Gestão de Ponto Eletrônico com Biometria

Sistema de **controle e gestão de jornada de trabalho com autenticação biométrica**, desenvolvido para automatizar o registro de ponto de funcionários.

A solução integra um terminal físico baseado em **ESP32**, equipado com leitor biométrico AS608 e display OLED, a uma aplicação web desenvolvida em PHP. A comunicação entre os dispositivos ocorre por meio de uma API REST, responsável pelo envio e processamento das marcações.

O sistema oferece recursos para gerenciamento de funcionários, acompanhamento de jornadas, controle de banco de horas, relatórios e auditoria de operações.

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/ESP32-Arduino-E7352C?logo=espressif&logoColor=white" alt="ESP32">
  <img src="https://img.shields.io/badge/Architecture-REST%20API-blue" alt="REST API">
  <img src="https://img.shields.io/badge/Status-Finalizado-success" alt="Status">
</p>

---

## Sumário

- [Visão geral](#-visão-geral)
- [Funcionalidades](#-funcionalidades)
- [Arquitetura do sistema](#-arquitetura-do-sistema)
- [Tecnologias utilizadas](#-tecnologias-utilizadas)
- [Requisitos](#-requisitos)
- [Instalação e configuração](#-instalação-e-configuração)
- [Terminal biométrico ESP32](#-terminal-biométrico-esp32)
- [API REST](#-api-rest)
- [Segurança](#-segurança)

---

## 🎯 Visão geral

O projeto foi desenvolvido com o objetivo de oferecer uma solução acessível e integrada para o controle de jornada de trabalho, utilizando identificação biométrica para garantir que os registros sejam associados ao funcionário correto.

O funcionamento acontece em três etapas principais:

1. **Identificação:** o funcionário posiciona o dedo no leitor biométrico AS608.
2. **Comunicação:** o ESP32 identifica a digital e envia o identificador biométrico à API do sistema por meio de uma requisição HTTP.
3. **Processamento:** o servidor valida a identificação, verifica as regras de registro e armazena a marcação no banco de dados.

As informações são disponibilizadas no painel web, permitindo o acompanhamento das atividades pelos administradores e funcionários.

## 🚀 Funcionalidades

### Painel administrativo

- Dashboard com visão geral das marcações e atividades do sistema.
- Cadastro, edição e gerenciamento de funcionários.
- Vinculação de identificadores biométricos aos funcionários.
- Gerenciamento de jornadas de trabalho.
- Cálculo e acompanhamento do banco de horas.
- Relatórios de jornada por período, com exportação em PDF.
- Ajuste e correção de marcações de ponto.
- Registro de auditoria das operações administrativas.
- Feed de eventos do terminal em tempo real.

### Área do funcionário

- Consulta do histórico pessoal de marcações.
- Visualização da jornada de trabalho.
- Acompanhamento do saldo de banco de horas.
- Emissão de comprovantes de registro de ponto em PDF.
- Envio de comprovantes por e-mail.
- Gerenciamento de perfil e alteração de senha.

### Terminal biométrico

- Identificação de funcionários por impressão digital.
- Comunicação com o servidor por Wi-Fi.
- Registro automático dos tipos de marcação:
  - Entrada.
  - Saída para intervalo.
  - Retorno do intervalo.
  - Saída.
- Display OLED de 0,96" para exibição de informações e resultados.
- Recebimento remoto de solicitações de cadastro biométrico.
- Envio de eventos ao painel administrativo.
- Autenticação do dispositivo por identificador e token.

## 🏗️ Arquitetura do sistema

A solução utiliza uma arquitetura cliente-servidor, na qual o ESP32 atua como terminal de identificação e comunicação, enquanto a aplicação PHP centraliza as regras de negócio e o gerenciamento das informações.

```text
┌──────────────────────┐
│                      │
│    TERMINAL FÍSICO   │
│                      │
│   ESP32 + AS608      │
│   Display OLED       │
│                      │
└──────────┬───────────┘
           │
           │ HTTP / JSON
           │ Wi-Fi
           ▼
┌──────────────────────┐
│                      │
│       API REST       │
│                      │
│    PHP 8.1+          │
│                      │
│  Autenticação        │
│  Validação           │
│  Regras de negócio   │
│                      │
└──────────┬───────────┘
           │
           ▼
┌──────────────────────┐
│                      │
│       MySQL          │
│                      │
│  Funcionários        │
│  Marcações           │
│  Jornadas            │
│  Auditoria           │
│                      │
└──────────────────────┘

           │
           ▼
┌──────────────────────┐
│    PAINEL WEB        │
│                      │
│  Área administrativa │
│  Área do funcionário │
│  Relatórios e PDFs   │
│                      │
└──────────────────────┘

           │
           ▼
      SMTP / E-mail
```

O backend foi desenvolvido em PHP puro, sem utilização de frameworks, com separação entre controllers, services e middleware. O projeto utiliza PDO para conexão com o banco de dados e Composer para gerenciamento de dependências, incluindo o PHPMailer.

## 🛠️ Tecnologias utilizadas

| Tecnologia | Aplicação |
|---|---|
| PHP 8.1+ | Backend e regras de negócio |
| MySQL 8 | Banco de dados relacional |
| HTML5 | Estrutura das páginas |
| CSS3 | Estilização e responsividade |
| JavaScript | Interatividade do painel |
| ESP32 | Processamento e comunicação do terminal |
| Arduino IDE | Desenvolvimento do firmware |
| AS608 | Identificação biométrica |
| OLED SSD1306 | Interface visual do terminal |
| HTTP / JSON | Comunicação entre ESP32 e servidor |
| Composer | Gerenciamento de dependências |
| PHPMailer | Envio de e-mails |

## 📋 Requisitos

Para executar o projeto, são necessários:

**Servidor e aplicação**

- PHP 8.1 ou superior.
- MySQL 8 ou MariaDB 10.6 ou superior.
- Apache ou Nginx.
- Composer.
- Extensões PHP: `pdo_mysql`, `mbstring` e `openssl`.

**Terminal físico**

- ESP32.
- Sensor biométrico AS608.
- Display OLED SSD1306 128x64.
- Arduino IDE.
- Bibliotecas Adafruit GFX e Adafruit SSD1306.

## ⚙️ Instalação e configuração

### 1. Clonar o repositório

```bash
git clone https://github.com/imnotavlar/pontoeletronico.git

cd pontoeletronico
```

### 2. Instalar as dependências

```bash
composer install
```

### 3. Configurar as variáveis de ambiente

Copie o arquivo de exemplo:

```bash
cp .env.example .env
```

Configure as informações necessárias:

- Credenciais de acesso ao MySQL.
- Configurações SMTP para envio de e-mails.
- Chave de aplicação (`APP_KEY`).
- Demais configurações exigidas pelo ambiente.

### 4. Configurar o banco de dados

Crie o banco de dados `ponto_eletronico` no MySQL e configure a conexão no arquivo `.env`.

### 5. Conta administradora inicial

O arquivo SQL `ponto_eletronico_com_admin.sql` disponibilizado junto ao projeto cria uma conta administradora inicial durante a importação do banco de dados.

**Credenciais iniciais:**

| Campo | Valor |
|---|---|
| Nome | Lidiane |
| E-mail | `admin@teste.com` |
| Senha inicial | `teste123` |
| Perfil | Administrador |

A senha é armazenada no banco como hash bcrypt, e não em texto puro.

> **Atenção:** essas credenciais são destinadas apenas à configuração inicial ou a ambientes de teste. Altere a senha após o primeiro acesso e não utilize essa senha em produção.

### 6. Configurar o servidor web

Configure o Apache ou Nginx para utilizar a pasta `public/` como diretório raiz (*Document Root*).

Em ambiente local, utilizando XAMPP ou Laragon, também é possível acessar:

```text
http://localhost/pontoeletronico/public
```

## 🔌 Terminal biométrico ESP32

O firmware responsável pelo funcionamento do terminal está localizado em:

```text
codigoesp/codigoesp.ino
```

### Configuração do hardware

| Componente | Conexão ESP32 |
|---|---|
| AS608 TX | GPIO 16 (RX2) |
| AS608 RX | GPIO 17 (TX2) |
| OLED SDA | GPIO 21 |
| OLED SCL | GPIO 22 |

### Configuração do firmware

1. Abra o arquivo `codigoesp.ino` na Arduino IDE.
2. Instale as bibliotecas Adafruit GFX e Adafruit SSD1306.
3. Configure as credenciais da rede Wi-Fi.
4. Informe o endereço IP do servidor e o caminho da API.
5. Configure o `deviceID` e o `deviceToken`, correspondentes ao dispositivo cadastrado no banco de dados.
6. Compile e grave o firmware no ESP32.

### Funcionamento

Após inicializar, o terminal conecta-se à rede Wi-Fi e estabelece comunicação com o servidor.

O ESP32 consulta periodicamente a API para verificar a existência de solicitações pendentes de cadastro biométrico. Quando um funcionário posiciona o dedo no sensor, o dispositivo realiza a identificação e envia o resultado ao servidor, que processa a marcação de acordo com as regras do sistema.

## 🌐 API REST

A API é responsável pela comunicação entre o terminal físico e o backend.

As requisições e respostas utilizam o formato JSON, com autenticação por identificador e token do dispositivo.

### Endpoints

| Método | Endpoint | Descrição |
|---|---|---|
| POST | `/api/ponto/registrar.php` | Registra uma marcação por identificação biométrica. |
| GET | `/api/ponto/enrollment_next.php` | Consulta a próxima solicitação de cadastro biométrico. |
| POST | `/api/ponto/enrollment_result.php` | Envia o resultado do cadastro realizado no sensor. |
| POST | `/api/terminal/evento.php` | Envia eventos do terminal para o painel administrativo. |

### Exemplo de resposta

```json
{
  "success": true,
  "message": "Entrada registrada",
  "data": {
    "employee": "Funcionário",
    "type": "entrada"
  }
}
```

## 🔐 Segurança

O sistema implementa mecanismos de proteção para garantir maior confiabilidade no processamento das informações:

- **Criptografia de senhas e tokens:** utilização de `password_hash()` com bcrypt.
- **Autenticação de dispositivos:** identificação e validação por token.
- **Gerenciamento de sessões:** cookies `HttpOnly` e `SameSite=Lax`, com expiração por inatividade.
- **Proteção contra XSS:** tratamento de saídas com `htmlspecialchars()`.
- **Rate Limiting:** limitação de requisições para reduzir abusos.
- **Intervalo entre marcações:** controle de tempo mínimo entre registros por meio de `RECORD_COOLDOWN_SECONDS`.
- **Auditoria:** registro de operações administrativas para rastreabilidade.

---

## 📌 Sobre o projeto

Projeto acadêmico desenvolvido com o objetivo de aplicar conhecimentos de desenvolvimento web, sistemas embarcados, integração de hardware e software, comunicação via API e gerenciamento de banco de dados.

**Desenvolvido por:**

- [Yago Avelar](https://github.com/imnotavlar)
- [Luiz Gustavo Mendonça](https://github.com/guzera1x)
- [Ricardo Augusto](https://github.com/ricardo-augusto22)