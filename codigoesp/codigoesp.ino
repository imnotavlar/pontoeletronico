#include <HardwareSerial.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>
#include <time.h>

HardwareSerial AS608(2);

#define RX2 16
#define TX2 17

// CONFIGURACAO LOCAL: preencha antes de gravar no ESP32.
const char* ssid = "NOME_DA_REDE_WIFI";
const char* password = "SENHA_DA_REDE_WIFI";

// URL base da instalacao, sem barra no final.
// Exemplo local: http://192.168.0.100/ponto
const char* apiBaseURL = "http://SEU_SERVIDOR/ponto";

// Endpoints da API
String apiURL = String(apiBaseURL) + "/api/ponto/registrar.php";
String nextURL = String(apiBaseURL) + "/api/ponto/enrollment_next.php";
String resultURL = String(apiBaseURL) + "/api/ponto/enrollment_result.php";
String eventoURL = String(apiBaseURL) + "/api/terminal/evento.php";

const char* deviceID = "ESP32-001";
const char* deviceToken = "COLOQUE_O_TOKEN_DO_DISPOSITIVO_AQUI";

unsigned long ultimaConsulta = 0;
const unsigned long intervaloConsulta = 15000;


// --------------------------------------------------
// DISPLAY OLED I2C 0,96" (SSD1306 128x64)
// --------------------------------------------------

#define OLED_SDA 21
#define OLED_SCL 22
#define OLED_WIDTH 128
#define OLED_HEIGHT 64

Adafruit_SSD1306 oled(OLED_WIDTH, OLED_HEIGHT, &Wire, -1);
bool oledDisponivel = false;

// Fuso horario de Brasilia: UTC-3, sem horario de verao.
const long GMT_OFFSET_SECONDS = -3 * 3600;
const int DAYLIGHT_OFFSET_SECONDS = 0;

// Eventos sao compartilhados com o loop; somente o loop atualiza o display.
portMUX_TYPE oledMux = portMUX_INITIALIZER_UNLOCKED;
bool eventoPontoAtivo = false;
bool eventoPontoErro = false;
int eventoModoOLED = 0; // 0 = ponto, 1 = instrucoes de cadastro
unsigned long eventoPontoAte = 0; // 0 = manter ate outro evento
char eventoNome[40] = "";
char eventoHora[9] = "";
char eventoData[11] = "";
char eventoTipo[22] = "";
char cadastroNome[22] = "";

// A fonte padrao da OLED nao tem acentos e cabem 21 caracteres por linha.
String textoOLED(String texto) {
  const char* trocas[][2] = {
    {"á", "a"}, {"à", "a"}, {"ã", "a"}, {"â", "a"}, {"é", "e"}, {"ê", "e"},
    {"í", "i"}, {"ó", "o"}, {"õ", "o"}, {"ô", "o"}, {"ú", "u"}, {"ç", "c"},
    {"Á", "A"}, {"À", "A"}, {"Ã", "A"}, {"Â", "A"}, {"É", "E"}, {"Ê", "E"},
    {"Í", "I"}, {"Ó", "O"}, {"Õ", "O"}, {"Ô", "O"}, {"Ú", "U"}, {"Ç", "C"}
  };

  for (auto& troca : trocas) texto.replace(troca[0], troca[1]);
  texto.trim();

  // Nome longo: mantem o primeiro e o ultimo nome.
  if (texto.length() > 21) {
    int primeiroEspaco = texto.indexOf(' ');
    int ultimoEspaco = texto.lastIndexOf(' ');
    if (primeiroEspaco > 0 && ultimoEspaco > primeiroEspaco) {
      texto = texto.substring(0, primeiroEspaco) + texto.substring(ultimoEspaco);
    }
  }

  return texto.substring(0, 21);
}

String rotuloTipoOLED(const String& tipo) {
  if (tipo == "entrada") return "ENTRADA";
  if (tipo == "saida_intervalo") return "SAIDA INTERVALO";
  if (tipo == "retorno_intervalo") return "RETORNO INTERVALO";
  if (tipo == "saida") return "SAIDA";
  return tipo;
}

void mostrarPontoNaOLED(const char* nome, bool erro = false, const char* tipo = "") {
  struct tm agora;
  char hora[9] = "--:--:--";
  char data[11] = "--/--/----";

  if (getLocalTime(&agora, 100)) {
    strftime(hora, sizeof(hora), "%H:%M:%S", &agora);
    strftime(data, sizeof(data), "%d/%m/%Y", &agora);
  }

  portENTER_CRITICAL(&oledMux);
  snprintf(eventoNome, sizeof(eventoNome), "%s", nome && nome[0] ? nome : "Funcionario");
  snprintf(eventoHora, sizeof(eventoHora), "%s", hora);
  snprintf(eventoData, sizeof(eventoData), "%s", data);
  snprintf(eventoTipo, sizeof(eventoTipo), "%s", tipo);
  eventoPontoAte = millis() + 3000;
  eventoPontoErro = erro;
  eventoModoOLED = 0;
  eventoPontoAtivo = true;
  portEXIT_CRITICAL(&oledMux);
}

// Mostra instrucoes de cadastro ate a proxima etapa (sem tempo limite).
void mostrarInstrucaoCadastroOLED(int etapa) {
  portENTER_CRITICAL(&oledMux);
  eventoModoOLED = 1;
  eventoPontoErro = false;
  eventoPontoAte = 0;
  if (etapa == 1) {
    snprintf(eventoNome, sizeof(eventoNome), "Coloque a digital");
  } else if (etapa == 2) {
    snprintf(eventoNome, sizeof(eventoNome), "Retire a digital");
  } else if (etapa == 3) {
    snprintf(eventoNome, sizeof(eventoNome), "Coloque novamente");
  } else {
    snprintf(eventoNome, sizeof(eventoNome), "Cadastro realizado!");
  }
  eventoPontoAtivo = true;
  portEXIT_CRITICAL(&oledMux);
}

void atualizarOLED() {
  static unsigned long ultimaAtualizacaoOLED = 0;

  if (!oledDisponivel) return;
  if (millis() - ultimaAtualizacaoOLED < 250) return;
  ultimaAtualizacaoOLED = millis();
  struct tm horario;

  if (oledDisponivel) {
    bool mostrarEvento;
    bool eventoErroLocal;
    int modoEventoLocal;
    char nomeLocal[40];
    char horaEventoLocal[9];
    char dataEventoLocal[11];
    char tipoLocal[22];
    char cadastroNomeLocal[22];

    portENTER_CRITICAL(&oledMux);
    mostrarEvento = eventoPontoAtivo && (eventoPontoAte == 0 || (long)(eventoPontoAte - millis()) > 0);
    eventoErroLocal = eventoPontoErro;
    modoEventoLocal = eventoModoOLED;
    snprintf(nomeLocal, sizeof(nomeLocal), "%s", eventoNome);
    snprintf(horaEventoLocal, sizeof(horaEventoLocal), "%s", eventoHora);
    snprintf(dataEventoLocal, sizeof(dataEventoLocal), "%s", eventoData);
    snprintf(tipoLocal, sizeof(tipoLocal), "%s", eventoTipo);
    snprintf(cadastroNomeLocal, sizeof(cadastroNomeLocal), "%s", cadastroNome);
    if (eventoPontoAtivo && !mostrarEvento) eventoPontoAtivo = false;
    portEXIT_CRITICAL(&oledMux);

    oled.clearDisplay();
    oled.setTextColor(SSD1306_WHITE);

    if (mostrarEvento) {
      // Displays bicolor amarelos podem ter uma faixa amarela no topo.
      // Todas as mensagens de evento comecam em y=16 para ficarem na area branca.
      if (modoEventoLocal == 1) {
        // Nome de quem esta sendo cadastrado, na faixa superior.
        oled.setTextSize(1);
        oled.setCursor(0, 0);
        oled.println(cadastroNomeLocal);

        if (strcmp(nomeLocal, "Coloque a digital") == 0) {
          oled.setTextSize(2);
          oled.setCursor(0, 18);
          oled.println("COLOQUE A");
          oled.setCursor(0, 40);
          oled.println("DIGITAL");
        } else if (strcmp(nomeLocal, "Retire a digital") == 0) {
          oled.setTextSize(2);
          oled.setCursor(0, 18);
          oled.println("RETIRE A");
          oled.setCursor(0, 40);
          oled.println("DIGITAL");
        } else if (strcmp(nomeLocal, "Coloque novamente") == 0) {
          oled.setTextSize(2);
          oled.setCursor(0, 18);
          oled.println("COLOQUE");
          oled.setCursor(0, 40);
          oled.println("NOVAMENTE");
        } else {
          oled.setTextSize(2);
          oled.setCursor(0, 16);
          oled.println("CADASTRO");
          oled.setCursor(0, 36);
          oled.println("REALIZADO!");
          oled.setTextSize(1);
          oled.setCursor(0, 56);
          oled.println("COM SUCESSO");
        }
      } else if (eventoErroLocal) {
        oled.setTextSize(2);
        oled.setCursor(0, 16);
        oled.println("ERRO!");
        oled.setTextSize(1);

        String motivo = String(nomeLocal);
        motivo.toLowerCase();
        if ((motivo.indexOf("digital") >= 0 || motivo.indexOf("biometria") >= 0) &&
            motivo.indexOf("cadastrada") >= 0) {
          oled.setCursor(0, 38);
          oled.println("DIGITAL NAO");
          oled.setCursor(0, 51);
          oled.println("CADASTRADA");
        } else if (motivo.indexOf("jornada") >= 0) {
          oled.setCursor(0, 38);
          oled.println("JORNADA DE HOJE");
          oled.setCursor(0, 51);
          oled.println("JA COMPLETA");
        } else if (motivo.indexOf("aguarde") >= 0 || motivo.indexOf("rapido") >= 0 ||
                   motivo.indexOf("recentemente") >= 0 || motivo.indexOf("segundos") >= 0) {
          oled.setCursor(0, 38);
          oled.println("AGUARDE PARA");
          oled.setCursor(0, 51);
          oled.println("TENTAR NOVAMENTE");
        } else if (motivo.indexOf("wifi") >= 0 || motivo.indexOf("conexao") >= 0 ||
                   motivo.indexOf("comunicacao") >= 0) {
          oled.setCursor(0, 38);
          oled.println("FALHA DE");
          oled.setCursor(0, 51);
          oled.println("CONEXAO");
        } else {
          oled.setCursor(0, 38);
          oled.println("TENTE");
          oled.setCursor(0, 51);
          oled.println("NOVAMENTE");
        }
      } else {
        oled.setTextSize(2);
        oled.setCursor(0, 16);
        oled.println("PONTO OK!");
        oled.setTextSize(1);
        oled.setCursor(0, 34);
        oled.println(nomeLocal);
        oled.setCursor(0, 44);
        oled.println(tipoLocal);
        oled.setCursor(0, 54);
        oled.println(horaEventoLocal);
      }
    } else {
      oled.setTextSize(1);
      oled.setCursor(0, 0);
      oled.println("Lidy Modas");

      if (WiFi.status() != WL_CONNECTED) {
        oled.setCursor(68, 0);
        oled.print("SEM WI-FI");
      }

      if (getLocalTime(&horario, 100)) {
        char dataTexto[20];
        char horaMinutos[8];
        char segundosTexto[5];

        strftime(dataTexto, sizeof(dataTexto), "%d/%m/%Y", &horario);
        strftime(horaMinutos, sizeof(horaMinutos), "%H:%M", &horario);
        strftime(segundosTexto, sizeof(segundosTexto), ":%S", &horario);

        oled.setTextSize(3);
        oled.setCursor(0, 17);
        oled.print(horaMinutos);

        oled.setTextSize(1);
        oled.setCursor(94, 30);
        oled.print(segundosTexto);

        oled.setTextSize(2);
        oled.setCursor(4, 48);
        oled.print(dataTexto);
      } else {
        oled.setTextSize(1);
        oled.setCursor(0, 24);
        oled.println("Sincronizando horario");
        oled.setCursor(0, 40);
        oled.println("Conecte ao Wi-Fi");
      }
    }

    oled.display();
  }
}

void iniciarOLED() {
  Wire.begin(OLED_SDA, OLED_SCL);

  // A maioria dos modulos OLED 0,96" usa o endereco 0x3C.
  oledDisponivel = oled.begin(SSD1306_SWITCHCAPVCC, 0x3C);

  // Tenta 0x3D caso o modulo use outro endereco I2C.
  if (!oledDisponivel) {
    oledDisponivel = oled.begin(SSD1306_SWITCHCAPVCC, 0x3D);
  }

  if (oledDisponivel) {
    oled.clearDisplay();
    oled.setTextColor(SSD1306_WHITE);
    oled.setTextSize(1);
    oled.setCursor(0, 0);
    oled.println("Lidy Modas");
    oled.println();
    oled.println("Iniciando...");
    oled.display();

    Serial.println("OLED inicializada.");
  } else {
    Serial.println("OLED nao encontrada. Confira ligacoes e endereco I2C.");
  }
}

void sincronizarHorarioBrasilia() {
  configTime(
    GMT_OFFSET_SECONDS,
    DAYLIGHT_OFFSET_SECONDS,
    "pool.ntp.org",
    "time.google.com",
    "time.nist.gov"
  );
  Serial.println("Sincronizando horario de Brasilia via NTP...");
}

// --------------------------------------------------
// COMUNICACAO COM AS608
// --------------------------------------------------

void limparSerial() {
  while (AS608.available()) AS608.read();
}

int lerResposta(byte* r, int maxTam,
                unsigned long timeout = 1500) {
  int n = 0;
  unsigned long inicio = millis();

  while (millis() - inicio < timeout) {
    while (AS608.available() && n < maxTam) {
      r[n++] = AS608.read();
    }

    if (n >= 9 &&
        r[0] == 0xEF && r[1] == 0x01) {
      int tamanho = (r[7] << 8) | r[8];
      int total = 9 + tamanho;

      if (total >= 12 && total <= maxTam && n >= total)
        return total;
    }

    delay(2);
  }

  return n;
}

int comandoAS608(byte comando,
                 const byte* parametros,
                 int quantidade,
                 byte* resposta,
                 int maxResposta,
                 unsigned long timeout = 1500) {
  byte pacote[32];

  if (quantidade > 20) return 0;

  pacote[0] = 0xEF;
  pacote[1] = 0x01;
  pacote[2] = 0xFF;
  pacote[3] = 0xFF;
  pacote[4] = 0xFF;
  pacote[5] = 0xFF;
  pacote[6] = 0x01;
  pacote[7] = 0x00;
  pacote[8] = quantidade + 3;
  pacote[9] = comando;

  for (int i = 0; i < quantidade; i++)
    pacote[10 + i] = parametros[i];

  unsigned int soma = 0;

  for (int i = 6; i < 10 + quantidade; i++)
    soma += pacote[i];

  pacote[10 + quantidade] = soma >> 8;
  pacote[11 + quantidade] = soma & 0xFF;

  limparSerial();
  AS608.write(pacote, 12 + quantidade);
  AS608.flush();

  return lerResposta(resposta, maxResposta, timeout);
}

bool comandoOK(byte comando,
               const byte* parametros,
               int quantidade,
               byte* resposta,
               unsigned long timeout = 1500) {
  int n = comandoAS608(
    comando, parametros, quantidade,
    resposta, 64, timeout
  );

  return n >= 12 &&
         resposta[0] == 0xEF &&
         resposta[1] == 0x01 &&
         resposta[9] == 0x00;
}

// --------------------------------------------------
// SENSOR
// --------------------------------------------------

int imagemDigital() {
  byte r[64];

  int n = comandoAS608(
    0x01, nullptr, 0, r, sizeof(r), 1200
  );

  if (n < 12 || r[0] != 0xEF || r[1] != 0x01)
    return -1;

  return r[9];
}

bool esperarDedo(bool presente, unsigned long limite) {
  unsigned long inicio = millis();

  while (millis() - inicio < limite) {
    atualizarOLED();
    int status = imagemDigital();
    atualizarOLED();

    if (presente && status == 0)
      return true;

    if (!presente && status == 0x02)
      return true;

    delay(100);
  }

  return false;
}

bool converterDigital(byte bufferId) {
  byte p[] = { bufferId };
  byte r[64];

  return comandoOK(0x02, p, 1, r);
}

int procurarDigital(int& score) {
  byte p[] = { 0x01, 0x00, 0x00, 0x00, 0xA0 };
  byte r[64];

  int n = comandoAS608(
    0x04, p, sizeof(p), r, sizeof(r), 2000
  );

  if (n < 16 || r[0] != 0xEF || r[1] != 0x01)
    return -1;

  if (r[9] != 0x00)
    return -1;

  score = (r[12] << 8) | r[13];

  return (r[10] << 8) | r[11];
}

// --------------------------------------------------
// WIFI - GERENCIAMENTO NAO BLOQUEANTE
// --------------------------------------------------

// O Wi-Fi e iniciado somente uma vez no setup.
// A reconexao automatica fica sob responsabilidade do driver.
// O loop nunca chama WiFi.mode(), WiFi.begin() ou WiFi.reconnect()
// enquanto o driver pode estar no meio de uma tentativa.
bool wifiInicializado = false;
bool wifiEstavaConectado = false;
bool avisoWiFiDesconectado = false;

void iniciarWiFi() {
  if (wifiInicializado) return;

  WiFi.mode(WIFI_STA);
  WiFi.setSleep(false);
  WiFi.setAutoReconnect(true);

  Serial.println("Iniciando Wi-Fi...");
  WiFi.begin(ssid, password);

  wifiInicializado = true;
}

bool atualizarWiFi() {
  if (!wifiInicializado) {
    iniciarWiFi();
    return false;
  }

  if (WiFi.status() == WL_CONNECTED) {
    if (!wifiEstavaConectado) {
      wifiEstavaConectado = true;
      avisoWiFiDesconectado = false;

      Serial.println();
      Serial.println("Wi-Fi conectado!");
      Serial.print("IP do ESP32: ");
      Serial.println(WiFi.localIP());

      sincronizarHorarioBrasilia();
    }
    return true;
  }

  if (wifiEstavaConectado) {
    wifiEstavaConectado = false;
    avisoWiFiDesconectado = false;
    Serial.println("Wi-Fi desconectado. Reconexao automatica ativada.");
  }

  if (!avisoWiFiDesconectado) {
    avisoWiFiDesconectado = true;
    Serial.println("Aguardando conexao Wi-Fi...");
  }

  // Nao chamar WiFi.begin(), WiFi.mode() ou WiFi.reconnect() aqui.
  // Isso evita reconfigurar a interface enquanto STA esta conectando.
  return false;
}

// Mantem o nome usado pelas rotinas HTTP.
// Apenas consulta/atualiza o estado; nao inicia outra conexao.
bool conectarWiFi() {
  return atualizarWiFi();
}


// --------------------------------------------------
// HTTP
// --------------------------------------------------

bool configurarHTTP(HTTPClient& http, const String& url) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("HTTP cancelado: Wi-Fi desconectado.");
    return false;
  }

  if (!http.begin(url)) {
    Serial.println("Falha ao inicializar HTTPClient.");
    return false;
  }

  // Cada requisicao usa sua propria conexao, encerrada com http.end().
  http.setReuse(false);
  http.setConnectTimeout(5000);
  http.setTimeout(8000);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-Device-Token", deviceToken);
  return true;
}

String extrairTextoJSON(const String& json, const char* chave) {
  String busca = String("\"") + chave + "\"";
  int pos = json.indexOf(busca);
  if (pos < 0) return "";
  pos = json.indexOf(':', pos + busca.length());
  if (pos < 0) return "";
  pos++;
  while (pos < (int)json.length() && (json[pos] == ' ' || json[pos] == '\"')) {
    if (json[pos] == '\"') break;
    pos++;
  }
  if (pos >= (int)json.length() || json[pos] != '\"') return "";
  pos++;
  int fim = json.indexOf('\"', pos);
  if (fim < 0) return "";
  String valor = json.substring(pos, fim);
  valor.replace("\\\"", "\"");
  return valor;
}

void enviarPonto(int biometricID) {
  if (!conectarWiFi()) {
    Serial.println("Sem Wi-Fi: ponto nao enviado.");
    mostrarPontoNaOLED("Sem conexao Wi-Fi", true);
    return;
  }

  HTTPClient http;
  if (!configurarHTTP(http, String(apiURL))) {
    mostrarPontoNaOLED("Falha de comunicacao", true);
    return;
  }

  String json = "{\"biometric_id\":";
  json += String(biometricID);
  json += ",\"device_id\":\"";
  json += deviceID;
  json += "\"}";

  int codigo = http.POST(json);
  Serial.print("Resposta registro de ponto: ");
  Serial.println(codigo);

  if (codigo > 0) {
    String resposta = http.getString();
    Serial.println(resposta);

    // Considera sucesso apenas quando a API confirma o registro.
    bool sucesso = (codigo >= 200 && codigo < 300) &&
      (resposta.indexOf("\"success\":true") >= 0 ||
       resposta.indexOf("Ponto registrado com sucesso") >= 0);

    if (sucesso) {
      String nome = extrairTextoJSON(resposta, "employee_name");
      if (nome.length() == 0) nome = extrairTextoJSON(resposta, "employeeName");
      if (nome.length() == 0) nome = extrairTextoJSON(resposta, "name");
      if (nome.length() == 0) nome = extrairTextoJSON(resposta, "employee");
      if (nome.length() == 0) nome = "ID " + String(biometricID);

      String tipo = rotuloTipoOLED(extrairTextoJSON(resposta, "type"));

      Serial.print("Ponto registrado para: ");
      Serial.println(nome);
      mostrarPontoNaOLED(textoOLED(nome).c_str(), false, tipo.c_str());
    } else {
      Serial.println("A API nao confirmou o registro.");
      String erro = extrairTextoJSON(resposta, "message");
      if (erro.length() == 0) erro = extrairTextoJSON(resposta, "error");
      if (erro.length() == 0) erro = extrairTextoJSON(resposta, "detail");
      String erroMinusculo = erro;
      erroMinusculo.toLowerCase();
      if (codigo == 429 || erroMinusculo.indexOf("aguarde") >= 0 ||
          erroMinusculo.indexOf("cooldown") >= 0 ||
          erroMinusculo.indexOf("muito rapido") >= 0 ||
          erroMinusculo.indexOf("muito rápido") >= 0 ||
          erroMinusculo.indexOf("recentemente") >= 0 ||
          erroMinusculo.indexOf("segundos") >= 0) {
        erro = "Aguarde antes de registrar";
      }
      if (erro.length() == 0) erro = "Registro recusado";
      Serial.print("Motivo do erro: ");
      Serial.println(erro);
      mostrarPontoNaOLED(erro.c_str(), true);
    }
  } else {
    Serial.println(http.errorToString(codigo));
    mostrarPontoNaOLED("Falha de comunicacao", true);
  }

  http.end();
}

// Avisa a tela web do terminal sobre leituras que nao viraram ponto.
void enviarEventoTerminal(const char* mensagem) {
  if (!conectarWiFi()) return;

  HTTPClient http;
  if (!configurarHTTP(http, String(eventoURL))) return;

  String json = "{\"device_id\":\"";
  json += deviceID;
  json += "\",\"type\":\"error\",\"message\":\"";
  json += mensagem;
  json += "\"}";

  int codigo = http.POST(json);

  Serial.print("Evento do terminal HTTP: ");
  Serial.println(codigo);

  http.end();
}

int extrairInteiro(const String& json, const char* chave) {
  String busca = String("\"") + chave + "\"";
  int pos = json.indexOf(busca);

  if (pos < 0) return -1;

  pos = json.indexOf(':', pos + busca.length());
  if (pos < 0) return -1;

  pos++;

  while (pos < (int)json.length() &&
         json[pos] == ' ')
    pos++;

  int fim = pos;

  while (fim < (int)json.length() &&
         json[fim] >= '0' && json[fim] <= '9')
    fim++;

  if (fim == pos) return -1;

  return json.substring(pos, fim).toInt();
}

// --------------------------------------------------
// CONSULTAR SOLICITACAO DE CADASTRO
// --------------------------------------------------

bool consultarCadastro(int& enrollmentID, int& biometricID) {
  if (!conectarWiFi()) return false;

  HTTPClient http;

  String url = String(nextURL) +
    "?device_id=" + deviceID;

  if (!configurarHTTP(http, url)) return false;

  int codigo = http.GET();

  if (codigo != 200) {
    Serial.print("Erro ao consultar cadastro: ");
    Serial.println(codigo);

    if (codigo > 0) Serial.println(http.getString());

    http.end();
    return false;
  }

  String resposta = http.getString();
  http.end();

  if (resposta.indexOf("\"pending\":true") < 0)
    return false;

  enrollmentID = extrairInteiro(
    resposta, "enrollment_id"
  );

  biometricID = extrairInteiro(
    resposta, "biometric_id"
  );

  String nome = textoOLED(extrairTextoJSON(resposta, "employee_name"));
  portENTER_CRITICAL(&oledMux);
  snprintf(cadastroNome, sizeof(cadastroNome), "%s", nome.c_str());
  portEXIT_CRITICAL(&oledMux);

  if (enrollmentID <= 0 ||
      biometricID < 1 || biometricID > 127) {
    Serial.println("Dados de cadastro invalidos.");
    return false;
  }

  return true;
}

// --------------------------------------------------
// ENVIAR RESULTADO DO CADASTRO
// --------------------------------------------------

void informarResultado(int enrollmentID,
                       bool sucesso,
                       const char* mensagem) {
  if (!conectarWiFi()) {
    Serial.println(
      "ATENCAO: nao foi possivel enviar o resultado."
    );
    return;
  }

  HTTPClient http;
  if (!configurarHTTP(http, String(resultURL))) return;

  String json = "{\"device_id\":\"";
  json += deviceID;
  json += "\",\"enrollment_id\":";
  json += String(enrollmentID);
  json += ",\"success\":";
  json += sucesso ? "true" : "false";
  json += ",\"message\":\"";
  json += mensagem;
  json += "\"}";

  int codigo = http.POST(json);

  Serial.print("Resultado do cadastro HTTP: ");
  Serial.println(codigo);

  if (codigo > 0)
    Serial.println(http.getString());
  else
    Serial.println(http.errorToString(codigo));

  http.end();
}

// Tira a OLED da instrucao de cadastro, que nao tem tempo limite.
void falharCadastro(int enrollmentID, const char* mensagem) {
  informarResultado(enrollmentID, false, mensagem);
  mostrarPontoNaOLED("Cadastro nao concluido", true);
}

// --------------------------------------------------
// EXECUTAR CADASTRO
// --------------------------------------------------

void executarCadastro(int enrollmentID, int biometricID) {
  Serial.println("\n==============================");
  Serial.println("NOVO CADASTRO BIOMETRICO");
  Serial.print("Solicitacao: ");
  Serial.println(enrollmentID);
  Serial.print("ID biometrico: ");
  Serial.println(biometricID);
  Serial.println("==============================");

  byte p[3];
  byte r[64];

  // Captura da primeira leitura
  Serial.println("Coloque o dedo no sensor...");
  mostrarInstrucaoCadastroOLED(1);

  if (!esperarDedo(true, 60000)) {
    falharCadastro(enrollmentID, "Tempo esgotado na primeira leitura.");
    return;
  }

  if (!converterDigital(0x01)) {
    falharCadastro(enrollmentID, "Falha na conversao da primeira leitura.");
    esperarDedo(false, 15000);
    return;
  }

  Serial.println("Primeira leitura concluida.");
  Serial.println("Retire o dedo.");
  mostrarInstrucaoCadastroOLED(2);

  if (!esperarDedo(false, 20000)) {
    falharCadastro(enrollmentID, "O dedo nao foi retirado do sensor.");
    return;
  }

  // Captura da segunda leitura
  Serial.println("Coloque o MESMO dedo novamente.");
  mostrarInstrucaoCadastroOLED(3);

  if (!esperarDedo(true, 60000)) {
    falharCadastro(enrollmentID, "Tempo esgotado na segunda leitura.");
    return;
  }

  if (!converterDigital(0x02)) {
    falharCadastro(enrollmentID, "Falha na conversao da segunda leitura.");
    esperarDedo(false, 15000);
    return;
  }

  // Combina as duas leituras
  if (!comandoOK(0x05, nullptr, 0, r)) {
    falharCadastro(enrollmentID, "As leituras nao formaram um modelo valido.");
    esperarDedo(false, 15000);
    return;
  }

  // Salva o modelo no ID solicitado pela API
  p[0] = 0x01;
  p[1] = (biometricID >> 8) & 0xFF;
  p[2] = biometricID & 0xFF;

  if (!comandoOK(0x06, p, 3, r)) {
    falharCadastro(enrollmentID, "Falha ao salvar a digital no AS608.");
    esperarDedo(false, 15000);
    return;
  }

  Serial.println("Digital salva no AS608!");

  informarResultado(
    enrollmentID, true,
    "Digital cadastrada com sucesso."
  );
  mostrarInstrucaoCadastroOLED(4);
  // Mostra a confirmacao por 3 segundos antes de voltar ao relogio.
  portENTER_CRITICAL(&oledMux);
  eventoPontoAte = millis() + 3000;
  portEXIT_CRITICAL(&oledMux);

  Serial.println("Retire o dedo.");
  esperarDedo(false, 20000);

  Serial.println("Cadastro finalizado.");
}

// --------------------------------------------------
// SETUP
// --------------------------------------------------

void setup() {
  Serial.begin(115200);
  AS608.begin(57600, SERIAL_8N1, RX2, TX2);

  delay(1000);
  iniciarOLED();

  Serial.println("\n==============================");
  Serial.println(" LIDY MODAS - ESP32");
  Serial.println("==============================");

  iniciarWiFi();

  Serial.println("Sistema iniciado. O Wi-Fi sera monitorado em segundo plano.");
}

// --------------------------------------------------
// LOOP
// --------------------------------------------------

void loop() {
  atualizarWiFi();
  atualizarOLED();

  // Consulta a fila periodicamente.
  if (millis() - ultimaConsulta >= intervaloConsulta) {
    ultimaConsulta = millis();

    int enrollmentID = -1;
    int biometricID = -1;

    if (consultarCadastro(enrollmentID, biometricID)) {
      executarCadastro(enrollmentID, biometricID);
      ultimaConsulta = millis();
      return;
    }
  }

  // Funcionamento normal: reconhecer digitais.
  int status = imagemDigital();

  if (status != 0) {
    delay(100);
    return;
  }

  Serial.println("Digital detectada.");

  if (!converterDigital(0x01)) {
    Serial.println("Falha ao converter digital.");
    esperarDedo(false, 10000);
    return;
  }

  int score = 0;
  int id = procurarDigital(score);

  if (id > 0) {
    Serial.println("==============================");
    Serial.println("DIGITAL RECONHECIDA!");
    Serial.print("Biometric ID: ");
    Serial.println(id);
    Serial.print("Score: ");
    Serial.println(score);

    enviarPonto(id);
  } else {
    Serial.println("Digital nao cadastrada.");
    mostrarPontoNaOLED("Digital nao cadastrada", true);
    enviarEventoTerminal("Digital não cadastrada ou não reconhecida.");
  }

  Serial.println("Retire o dedo.");
  esperarDedo(false, 15000);
  Serial.println("Aguardando digital...");
}