# 👁️ Monitor C.R.I.S. — Ordem Paranormal

![PHP](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![REST API](https://img.shields.io/badge/REST%20API-FF5722?style=for-the-badge&logo=fastapi&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?style=for-the-badge&logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?style=for-the-badge&logo=css3&logoColor=white)

> **Projeto Full-Stack & Modelagem de Banco de Dados Relacional**  
> Desenvolvido por **João Vitor do Nascimento Saravalli**  
> 📚 **Fonte Oficial dos Dados e Estatísticas:** [Ordem Paranormal Wiki (Fandom)](https://ordemparanormal.fandom.com/wiki/Ordem_Paranormal_Wiki)

---

## 📋 Sobre o Projeto

O **Monitor C.R.I.S. – Ordem Paranormal** é uma plataforma web full-stack inspirada no sistema **C.R.I.S.** de *Ordem Paranormal*, composta por um **dashboard analítico interativo** e um **terminal administrativo CRUD**. O sistema foi projetado para rastrear e consolidar o tempo de tela (horas acumuladas por sessão), a evolução de identidade (codinomes por temporada), facções e o status cronológico episódio a episódio dos personagens ao longo das campanhas.

Todos os dados catalogados no banco de dados — incluindo duração das sessões, participações por episódio, codinomes, afiliações e status de vida — são extraídos e referenciados diretamente a partir da **[Ordem Paranormal Wiki](https://ordemparanormal.fandom.com/wiki/Ordem_Paranormal_Wiki)**.

A arquitetura une um banco de dados relacional em **MySQL**, uma **API REST própria em PHP com PDO** e uma interface responsiva em **JavaScript, HTML5 e CSS3**.

> ⚠️ **Nota sobre Execução e Dados de Demonstração:**  
> O banco de dados relacional (**MySQL**) e a API back-end (**PHP**) foram estruturados para rodar em ambiente local (`localhost` via XAMPP/WAMP/MySQL Workbench). Para visualização estática ou demonstrações sem servidor PHP/MySQL ativo, a interface opera com **dados fixos (mock/fallback) diretamente no código**, preservando a exibição dos rankings, filtros e indicadores visuais.

---

## ✨ Principais Funcionalidades & Regras de Negócio

### 📊 Dashboard Analítico & Ranking Consolidado
* **Rastreamento de Tempo de Tela:** Cálculo automático de horas e minutos acumulados por personagem com base nas participações registradas em cada episódio/sessão.
* **Ranking Dinâmico Multifiltrável:** Ordenação em tempo real por tempo de exposição, permitindo filtrar personagens por **temporada/campanha**, **facção/organização**, **status de vida** ou **busca por nome/codinome**.
* **Indicadores Consolidados:** Visão geral do total de horas monitoradas, episódios catalogados e distribuição de personagens ativos, desaparecidos ou falecidos.

### 🧬 Regras de Negócio Cronológicas
* **Propagação Cronológica de Status de Vida:** Alterações no estado de um personagem em um episódio específico (ex: *Vivo*, *Morto*, *Desaparecido*, *Enlouquecido*) propagam-se de forma coerente na linha do tempo das temporadas subsequentes.
* **Histórico de Codinomes e Identidades por Temporada:** Suporte à evolução narrativa dos personagens, mantendo o vínculo único do personagem no banco enquanto registra diferentes nomes, codinomes ou afiliações em cada campanha.

### 🖥️ Terminal Administrativo (CRUD)
* **Gerenciamento Completo de Entidades:** Interface dedicada para criar, consultar, editar e excluir **Temporadas**, **Episódios**, **Personagens** e **Participações por Sessão**.
* **Integridade Referencial:** Validações no back-end em PHP (PDO) e chaves estrangeiras no MySQL para evitar registros órfãos ou duplicidade de participação no mesmo episódio.

---

## 🗄️ Arquitetura & Estrutura Relacional (MySQL)

O banco de dados foi modelado para separar entidades fixas de registros temporais por episódio:

| Entidade / Tabela | Responsabilidade no Sistema |
| :--- | :--- |
| `temporadas` | Cataloga as campanhas/temporadas de *Ordem Paranormal* e sua ordem cronológica. |
| `episodios` | Registra cada sessão/episódio vinculado a uma temporada, incluindo duração e ordem de exibição. |
| `personagens` | Armazena o registro base de cada personagem, facção principal e metadados gerais. |
| `personagem_temporada` | Gerencia codinomes, identidades e variações específicas de um personagem dentro de cada campanha. |
| `participacoes` | Relaciona personagens aos episódios, registrando tempo de tela na sessão e o status de vida resultante naquele ponto da cronologia. |

---

## 🚀 Como Executar em Ambiente Local (`localhost`)

Para rodar o sistema completo com persistência dinâmica no banco de dados:

1. **Clone o repositório:**
   ```bash
   git clone [https://github.com/JVSARAVALLI/banco-de-horas-ORDEM-PARANORMAL.git](https://github.com/JVSARAVALLI/banco-de-horas-ORDEM-PARANORMAL.git)
