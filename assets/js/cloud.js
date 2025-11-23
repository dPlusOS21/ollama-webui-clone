class CloudManager {
    constructor() {
        this.cloudEnabled = false;
        this.cloudModels = [];
        this.init();
    }

    async init() {
        await this.checkCloudStatus();
        await this.loadCloudModels();
    }

    async checkCloudStatus() {
        try {
            const response = await fetch('/api/cloud.php?action=test_connection');
            const data = await response.json();
            this.cloudEnabled = data.success;
            return data.success;
        } catch (error) {
            console.error('Cloud status check failed:', error);
            this.cloudEnabled = false;
            return false;
        }
    }

    async loadCloudModels() {
        try {
            const response = await fetch('/api/cloud.php?action=get_models');
            const data = await response.json();
            this.cloudModels = data.models || [];
            return this.cloudModels;
        } catch (error) {
            console.error('Failed to load cloud models:', error);
            this.cloudModels = [];
            return [];
        }
    }

    async setApiKey(apiKey) {
        try {
            const response = await fetch('/api/cloud.php?action=set_api_key', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ api_key: apiKey })
            });
            const data = await response.json();
            return data.success;
        } catch (error) {
            console.error('Failed to set API key:', error);
            return false;
        }
    }

    isCloudModel(modelName) {
        return modelName.includes('-cloud') || this.cloudModels.some(m => m.name === modelName);
    }

    getCloudModelInfo(modelName) {
        return this.cloudModels.find(m => m.name === modelName);
    }
}

// Integrazione con l'app principale
class CloudIntegration {
    constructor(app, cloudManager) {
        this.app = app;
        this.cloudManager = cloudManager;
        this.setupUI();
    }

    setupUI() {
        this.createModelSourceSelector();
        this.updateModelList();
    }

    createModelSourceSelector() {
        const modelSelector = document.querySelector('.model-selector');
        if (!modelSelector) return;

        const sourceSelector = document.createElement('div');
        sourceSelector.className = 'model-source-selector';
        sourceSelector.innerHTML = `
            <div class="source-tabs">
                <div class="source-tab active" data-source="local">Locale</div>
                <div class="source-tab" data-source="cloud">Cloud</div>
            </div>
        `;

        modelSelector.parentNode.insertBefore(sourceSelector, modelSelector);

        // Event listeners per i tab
        sourceSelector.querySelectorAll('.source-tab').forEach(tab => {
            tab.addEventListener('click', () => {
                sourceSelector.querySelectorAll('.source-tab').forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                this.onSourceChange(tab.dataset.source);
            });
        });
    }

    onSourceChange(source) {
        this.currentSource = source;
        this.updateModelList();
        
        // Aggiorna l'UI per mostrare i benefici del cloud quando selezionato
        this.showCloudBenefits(source === 'cloud');
    }

    async updateModelList() {
        const modelSelect = document.getElementById('modelSelect');
        if (!modelSelect) return;

        const currentValue = modelSelect.value;
        
        if (this.currentSource === 'cloud' && this.cloudManager.cloudEnabled) {
            await this.loadCloudModelsIntoSelect(modelSelect);
        } else {
            await this.loadLocalModelsIntoSelect(modelSelect);
        }

        // Ripristina il valore selezionato se possibile
        if (currentValue && modelSelect.querySelector(`option[value="${currentValue}"]`)) {
            modelSelect.value = currentValue;
        }
    }

    async loadCloudModelsIntoSelect(select) {
        select.innerHTML = '<option value="">Caricamento modelli cloud...</option>';
        
        const models = await this.cloudManager.loadCloudModels();
        
        select.innerHTML = '<option value="">Seleziona un modello cloud...</option>';
        models.forEach(model => {
            const option = document.createElement('option');
            option.value = model.name;
            option.textContent = `${model.name} ☁️`;
            option.title = `Dimensione: ${model.size || 'N/A'}`;
            select.appendChild(option);
        });

        if (models.length === 0) {
            select.innerHTML = '<option value="">Nessun modello cloud disponibile</option>';
        }
    }

    async loadLocalModelsIntoSelect(select) {
        // Utilizza il metodo esistente dell'app per caricare i modelli locali
        await this.app.loadModels();
    }

    showCloudBenefits(show) {
        // Rimuovi benefici esistenti
        const existingBenefits = document.querySelector('.cloud-benefits');
        if (existingBenefits) {
            existingBenefits.remove();
        }

        if (show) {
            const inputContainer = document.querySelector('.input-container');
            const benefits = document.createElement('div');
            benefits.className = 'cloud-benefits';
            benefits.innerHTML = `
                <h4>✅ Vantaggi dei Modelli Cloud</h4>
                <ul>
                    <li>Modelli di grandi dimensioni</li>
                    <li>Nessun consumo di risorse locali</li>
                    <li>Risparmio batteria</li>
                    <li>Accesso a modelli specializzati</li>
                </ul>
            `;
            inputContainer.parentNode.insertBefore(benefits, inputContainer);
        }
    }

    // Metodo per inviare messaggi che tiene conto della fonte
    async sendCloudMessage(message, model, chatId = null) {
        const isCloud = this.currentSource === 'cloud';
        
        const payload = {
            message: message,
            chat_id: chatId,
            model: model,
            is_cloud: isCloud
        };

        try {
            const response = await fetch('/api/messages.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(payload)
            });

            if (!response.ok) {
                throw new Error('Errore del server');
            }

            return response;
        } catch (error) {
            console.error('Error sending cloud message:', error);
            throw error;
        }
    }
}

// Integrazione con l'app principale esistente
document.addEventListener('DOMContentLoaded', async () => {
    const cloudManager = new CloudManager();
    await cloudManager.init();
    
    const app = new OllamaWebUI();
    const cloudIntegration = new CloudIntegration(app, cloudManager);
    
    // Sovrascrivi il metodo sendMessage dell'app principale
    const originalSendMessage = app.sendMessage.bind(app);
    app.sendMessage = async function() {
        if (cloudIntegration.currentSource === 'cloud') {
            await cloudIntegration.sendCloudMessage.apply(cloudIntegration, arguments);
        } else {
            await originalSendMessage();
        }
    };
});
