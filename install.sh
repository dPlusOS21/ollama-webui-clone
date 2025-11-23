# Installa PHP e estensioni necessarie (Ubuntu/Debian)
sudo apt update
sudo apt install php php-sqlite3 php-curl php-json

# Installa Ollama
curl -fsSL https://ollama.com/install.sh | sh
ollama serve &
ollama pull llama2
