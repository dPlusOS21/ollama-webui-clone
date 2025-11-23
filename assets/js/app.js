class SidebarManager {
    constructor() {
        this.sidebarCollapsed = false;
        this.init();
    }

    init() {
        this.sidebar = document.getElementById('sidebar');
        this.sidebarToggle = document.getElementById('sidebarToggle');
        
        if (!this.sidebar || !this.sidebarToggle) {
            console.error('Sidebar items not found');
            return;
        }

        console.log('SidebarManager initialized');
        
        // Initialize the state based on the screen size
        this.sidebarCollapsed = window.innerWidth <= 768;
        this.updateSidebarState();
        
        // Event listener for toggle
        this.sidebarToggle.addEventListener('click', () => {
            console.log('Toggle clicked, current status:', this.sidebarCollapsed);
            this.toggleSidebar();
        });

        // Resize management for responsive
        window.addEventListener('resize', () => {
            this.handleResize();
        });
    }

    updateSidebarState() {
        console.log('Sidebar status update:', this.sidebarCollapsed);
        
        if (this.sidebarCollapsed) {
            this.sidebar.classList.add('collapsed');
            this.sidebarToggle.style.left = '0';
        } else {
            this.sidebar.classList.remove('collapsed');
            this.sidebarToggle.style.left = '260px';
        }
    }

    toggleSidebar() {
        this.sidebarCollapsed = !this.sidebarCollapsed;
        console.log('New sidebar status:', this.sidebarCollapsed);
        this.updateSidebarState();
    }

    handleResize() {
        const isMobile = window.innerWidth <= 768;
        console.log('Resize, mobile:', isMobile);
        
        if (isMobile && !this.sidebarCollapsed) {
            this.sidebarCollapsed = true;
            this.updateSidebarState();
        } else if (!isMobile && this.sidebarCollapsed) {
            this.sidebarCollapsed = false;
            this.updateSidebarState();
        }
    }
}

// Global functions for code management
function copyCode(button) {
    const codeBlock = button.closest('.code-block');
    const codeElement = codeBlock.querySelector('code');
    const codeText = codeElement.textContent;
    
    navigator.clipboard.writeText(codeText).then(() => {
        // Visual feedback
        const originalHTML = button.innerHTML;
        button.innerHTML = `
            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
            </svg>
        `;
        button.style.color = '#10a37f';
        
        setTimeout(() => {
            button.innerHTML = originalHTML;
            button.style.color = '';
        }, 2000);
    }).catch(err => {
        console.error('Code copy error:', err);
        // Fallback for older browsers
        const textArea = document.createElement('textarea');
        textArea.value = codeText;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
        
        // Visual feedback also for fallback
        const originalHTML = button.innerHTML;
        button.innerHTML = `
            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
            </svg>
        `;
        button.style.color = '#10a37f';
        
        setTimeout(() => {
            button.innerHTML = originalHTML;
            button.style.color = '';
        }, 2000);
    });
}

function downloadCode(button) {
    const codeBlock = button.closest('.code-block');
    const language = codeBlock.querySelector('.code-language').textContent.toLowerCase();
    const codeElement = codeBlock.querySelector('code');
    const codeText = codeElement.textContent;
    const filename = `code.${language === 'text' ? 'txt' : language}`;
    
    const blob = new Blob([codeText], { type: 'text/plain' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// Configure Marked.js to use Highlight.js
function configureMarked() {
    if (typeof marked === 'undefined' || typeof hljs === 'undefined') {
        console.warn('Marked.js or Highlight.js are not available');
        return;
    }
    
    marked.setOptions({
        highlight: function(code, language) {
            // If the language is specified and supported
            const validLanguage = language && hljs.getLanguage(language) ? language : 'plaintext';
            
            try {
                return hljs.highlight(code, { language: validLanguage }).value;
            } catch (err) {
                console.warn('Specific language highlighting error:', err);
                try {
                    return hljs.highlightAuto(code).value;
                } catch (err2) {
                    console.warn('Auto highlight error:', err2);
                    return code;
                }
            }
        },
        langPrefix: 'hljs language-',
        breaks: true,
        gfm: true
    });
    
    console.log('Marked.js configured with Highlight.js');
}

// Function to improve code blocks - FIXED VERSION
function enhanceCodeBlocks() {
    console.log('Enhancing code blocks...');
    
    document.querySelectorAll('pre').forEach(pre => {
        // If the header already exists, do nothing.
        if (pre.querySelector('.code-header')) return;
        
        // Try to determine the language
        let language = 'TEXT';
        const codeElement = pre.querySelector('code');
        
        if (codeElement) {
            // Extract language from classes
            const classList = codeElement.className.split(' ');
            const langClass = classList.find(cls => cls.startsWith('language-'));
            if (langClass) {
                language = langClass.replace('language-', '').toUpperCase();
            }
        }
        
        const codeContent = pre.innerHTML;
        
        // Create the new structure with header and buttons
        const newStructure = `
            <div class="code-header">
                <span class="code-language">${language}</span>
                <div class="code-actions">
                    <button class="code-copy-btn" onclick="copyCode(this)" title="Copy code">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/>
                        </svg>
                    </button>
                    <button class="code-download-btn" onclick="downloadCode(this)" title="Download code">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/>
                        </svg>
                    </button>
                </div>
            </div>
            ${codeContent}
        `;
        
        pre.innerHTML = newStructure;
        pre.classList.add('code-block');
        
        // FIX: Re-select code element after editing innerHTML
        const newCodeElement = pre.querySelector('code');
        
        // Apply Highlight.js to your code
        if (newCodeElement && typeof hljs !== 'undefined') {
            try {
                hljs.highlightElement(newCodeElement);
            } catch (err) {
                console.warn('Error while highlighting:', err);
            }
        }
    });
    
    console.log('Code blocks enhanced');
}

class OllamaWebUI {
    constructor() {
        this.currentChatId = null;
        this.isLoading = false;
        this.sidebarManager = new SidebarManager();
        this.attachedFiles = [];
        this.maxFileSize = 10 * 1024 * 1024; // 10MB
        // We don't call init() here - it will be called explicitly later
    }

    async initialize() {
        console.log('=== OLLAMAWEBUI INITIALIZE ===');
        await this.init();
    }

    async init() {
        console.log('=== OLLAMAWEBUI INIT ===');
        
        // Configure Marked.js
        configureMarked();
        
        // Initialize the observer for code blocks
        this.initCodeBlockObserver();
        
        // Initialize file management
        this.setupFileAttachments();
        
        await this.testModelsEndpoint();
        await this.loadModels();
        await this.loadChats();
        this.setupEventListeners();
        this.setupAutoResize();
        
        // Enhance initial code blocks
        setTimeout(() => {
            enhanceCodeBlocks();
        }, 100);
        
        console.log('=== OLLAMAWEBUI INIT COMPLETED ===');
    }

    initCodeBlockObserver() {
        // Enhance existing code blocks
        enhanceCodeBlocks();
        
        // Note the DOM changes for new code blocks
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.addedNodes && mutation.addedNodes.length > 0) {
                    enhanceCodeBlocks();
                }
            });
        });
        
        // start observing the message container
        const messagesContainer = document.getElementById('messagesContainer');
        if (messagesContainer) {
            observer.observe(messagesContainer, {
                childList: true,
                subtree: true
            });
        }
    }

async testModelsEndpoint() {
    console.log('=== MANUAL TESTING OF ENDPOINT MODELS ===');
    
    try {
        // Testing only via PHP proxy (HTTPS)
        console.log('1. Test endpoint PHP...');
        const phpResponse = await fetch('api/ollama.php?action=models');
        const phpText = await phpResponse.text();
        console.log('PHP Response status:', phpResponse.status);
        console.log('PHP Response text:', phpText.substring(0, 300) + '...');
        
        // Let's completely remove the direct call to Ollama
        console.log('2. Ollama API test skipped to avoid mixed content.');
        
    } catch (error) {
        console.error('Test manual error:', error);
    }
}

    async loadModels() {
        try {
            console.log('=== LOADING MODELS ===');
            
            const response = await fetch('api/ollama.php?action=models&t=' + Date.now());
            
            console.log('Status models:', response.status);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const data = await response.json();
            console.log('Model data received:', data);
            
            this.populateModelSelect(data);
            console.log('=== MODELS SUCCESSFULLY UPLOADED ===');
            
        } catch (error) {
            console.error('=== ERROR LOADING MODELS ===', error);
            this.showError('Unable to load models: ' + error.message);
            
            // Fallback with hardcoded models
            this.populateModelSelect({
                local: [
                    { name: 'mistral:latest' }
                ],
                cloud: [
                    { name: 'deepseek-v3.1:671b-cloud' }
                ],
                models: [
                    { name: 'mistral:latest' },
                    { name: 'deepseek-v3.1:671b-cloud' }
                ]
            });
        }
    }

    populateModelSelect(data) {
        const select = document.getElementById('modelSelect');
        select.innerHTML = '<option value="">Select a model...</option>';
        
        let models = [];
        
        // Handles multiple response formats
        if (data.models && Array.isArray(data.models)) {
            models = data.models;
        } else if (data.local && Array.isArray(data.local)) {
            models = [...(data.local || []), ...(data.cloud || [])];
        } else if (Array.isArray(data)) {
            models = data;
        } else {
            console.warn('Unrecognized models data format:', data);
            models = [];
        }
        
        console.log('Models to view:', models);
        
        // Populate the dropdown
        models.forEach(model => {
            const option = document.createElement('option');
            const modelName = model.name || model;
            option.value = modelName;
            
            // Add icon for cloud models
            const isCloud = modelName.includes('cloud') || (model.remote_model && model.remote_model !== '');
            option.textContent = modelName + (isCloud ? ' ☁️' : ' 🖥️');
            
            select.appendChild(option);
        });

        // Auto-select if there is only one model
        if (models.length === 1) {
            select.selectedIndex = 1;
            console.log('Self-selected single model:', models[0].name);
        }
        
        // If there are models, select the first room by default
        if (models.length > 0 && data.local && data.local.length > 0) {
            const firstLocalModel = data.local[0].name || data.local[0];
            select.value = firstLocalModel;
            console.log('First local model selected:', firstLocalModel);
        }
    }

    async loadChats() {
        try {
            console.log('Loading chat list...');
            
            const response = await fetch('api/chats.php', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                }
            });
            
            console.log('Status chats response:', response.status);
            
            if (!response.ok) {
                if (response.status === 404) {
                    console.log('No chats found (404)');
                    this.renderChats([]);
                    return;
                }
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const contentType = response.headers.get("content-type");
            console.log('Content-Type chats:', contentType);
            
            if (!contentType || !contentType.includes("application/json")) {
                const text = await response.text();
                console.warn('Non-JSON response from chats.php:', text.substring(0, 200));
                throw new Error("The response is not JSON");
            }
            
            const chats = await response.json();
            console.log('Chats loaded:', chats);
            this.renderChats(chats);
            
        } catch (error) {
            console.error('Error loading chats:', error);
            this.showError('Unable to load chat list.');
            this.renderChats([]);
        }
    }

    renderChats(chats) {
        const chatList = document.getElementById('chatList');
        
        if (!chats || chats.length === 0) {
            chatList.innerHTML = `
                <div style="padding: 20px; text-align: center; color: #666; font-size: 14px;">
                    No chats yet.<br>Create your first chat!
                </div>
            `;
            return;
        }

        chatList.innerHTML = '';
        chats.forEach(chat => {
            const chatElement = this.createChatElement(chat);
            chatList.appendChild(chatElement);
        });
    }

    createChatElement(chat) {
        const chatElement = document.createElement('div');
        chatElement.className = `chat-item ${this.currentChatId === chat.id ? 'active' : ''}`;
        chatElement.setAttribute('data-chat-id', chat.id);
        chatElement.innerHTML = `
            <div class="chat-item-header">
                <div class="chat-item-content">
                    <div class="chat-item-title" data-chat-id="${chat.id}">${this.escapeHtml(chat.title)}</div>
                    <div class="chat-item-preview">${this.escapeHtml(chat.last_message || 'New conversation')}</div>
                </div>
                <div class="chat-item-actions">
                    <button class="edit-chat-btn" title="Edit title">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                        </svg>
                    </button>
                    <button class="delete-chat-btn" title="Delete chat">×</button>
                </div>
            </div>
        `;
        
        // Click on the chat to load it
        chatElement.addEventListener('click', (e) => {
            // Don't load chat if you click edit or delete buttons
            if (e.target.closest('.edit-chat-btn') || e.target.closest('.delete-chat-btn')) {
                return;
            }
            this.loadChat(chat.id);
            if (window.innerWidth <= 768) {
                this.sidebarManager.toggleSidebar();
            }
        });

        // Event listener for the edit button
        const editBtn = chatElement.querySelector('.edit-chat-btn');
        editBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            this.editChatTitle(chat.id, chat.title);
        });

        // Event listener for the delete button
        const deleteBtn = chatElement.querySelector('.delete-chat-btn');
        deleteBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            this.deleteChat(chat.id);
        });

        return chatElement;
    }

    // Edit the chat title
    editChatTitle(chatId, currentTitle) {
        const titleElement = document.querySelector(`.chat-item-title[data-chat-id="${chatId}"]`);
        if (!titleElement) return;

        // Save the original content
        const originalTitle = currentTitle;

        // Create an input field
        const input = document.createElement('input');
        input.type = 'text';
        input.value = originalTitle;
        input.className = 'chat-title-input';
        
        // Replace title with input
        titleElement.style.display = 'none';
        titleElement.parentNode.insertBefore(input, titleElement.nextSibling);
        
        // Focus on input
        input.focus();
        input.select();

        // Save when pressing Enter or losing focus
        const saveTitle = () => {
            const newTitle = input.value.trim();
            
            if (newTitle && newTitle !== originalTitle) {
                this.updateChatTitle(chatId, newTitle);
            } else {
                // Restore the original title
                titleElement.style.display = '';
                input.remove();
            }
        };

        // Cancel when pressing Esc
        const cancelEdit = () => {
            titleElement.style.display = '';
            input.remove();
        };

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                saveTitle();
            } else if (e.key === 'Escape') {
                cancelEdit();
            }
        });

        input.addEventListener('blur', () => {
            // Small delay to allow clicking on the save button if present
            setTimeout(saveTitle, 200);
        });
    }

    async updateChatTitle(chatId, newTitle) {
        try {
            console.log('Chat title update:', chatId, newTitle);
            
            const response = await fetch('api/chats.php', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    chat_id: chatId,
                    title: newTitle
                })
            });

            // Read the answer as text first
            const responseText = await response.text();
            console.log('Server response (text):', responseText);
            console.log('Status:', response.status);
            
            if (!response.ok) {
                throw new Error(responseText || `Errore HTTP! status: ${response.status}`);
            }

            // If the answer is blank, consider it successful.
            if (!responseText.trim()) {
                console.log('If the answer is blank, consider it successful.');
            } else {
                // Try to parse as JSON if there is content
                try {
                    const result = JSON.parse(responseText);
                    console.log('Server response (JSON):', result);
                } catch (jsonError) {
                    console.warn('The response is not valid JSON, but the status is OK');
                }
            }

            // Update the element in the DOM
            const titleElement = document.querySelector(`.chat-item-title[data-chat-id="${chatId}"]`);
            if (titleElement) {
                titleElement.textContent = newTitle;
                titleElement.style.display = '';
                
                // Remove the input field
                const input = titleElement.parentNode.querySelector('.chat-title-input');
                if (input) {
                    input.remove();
                }
            }

            this.showError('Title updated successfully', 'success');
            
        } catch (error) {
            console.error('Chat title update error:', error);
            this.showError('Unable to update title: ' + error.message);
            
            // Restore original item if error occurs
            const titleElement = document.querySelector(`.chat-item-title[data-chat-id="${chatId}"]`);
            if (titleElement) {
                titleElement.style.display = '';
                const input = titleElement.parentNode.querySelector('.chat-title-input');
                if (input) {
                    input.remove();
                }
            }
        }
    }

    async createNewChat() {
        this.currentChatId = null;
        document.getElementById('messagesContainer').innerHTML = this.createWelcomeMessage();
        document.getElementById('messageInput').value = '';
        document.getElementById('messageInput').focus();
        
        document.querySelectorAll('.chat-item').forEach(item => {
            item.classList.remove('active');
        });

        if (window.innerWidth <= 768) {
            this.sidebarManager.toggleSidebar();
        }
    }

    createWelcomeMessage() {
        return `
            <div class="welcome-message">
                <div class="welcome-icon">🤖</div>
                <h1>Welcome to Ollama WebUI</h1>
                <p>choose a model and start chatting</p>
            </div>
        `;
    }

    async loadChat(chatId) {
        try {
            console.log('Attempting to load chat:', chatId);
            
            const response = await fetch(`api/messages.php?chat_id=${chatId}`);
            console.log('Status response:', response.status);
            console.log('Response ok:', response.ok);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const contentType = response.headers.get("content-type");
            if (!contentType || !contentType.includes("application/json")) {
                const responseText = await response.text();
                console.log('Response text (non JSON):', responseText);
                throw new Error("The response is not valid JSON");
            }
            
            const messages = await response.json();
            console.log('Messages uploaded', messages);
            
            this.renderMessages(messages);
            this.currentChatId = chatId;
            
            document.querySelectorAll('.chat-item').forEach(item => {
                item.classList.remove('active');
            });
            
            const activeChat = document.querySelector(`.chat-item[data-chat-id="${chatId}"]`);
            if (activeChat) {
                activeChat.classList.add('active');
            }
            
            // Enhance code blocks after loading
            setTimeout(() => {
                enhanceCodeBlocks();
            }, 100);
            
        } catch (error) {
            console.error('Detailed error loading messages:', error);
            this.showError('Failed to load chat.');
        }
    }

    renderMessages(messages) {
        const container = document.getElementById('messagesContainer');
        container.innerHTML = '';

        if (!messages || messages.length === 0) {
            container.innerHTML = this.createWelcomeMessage();
            return;
        }

        messages.forEach(message => {
            const messageElement = this.createMessageElement(message);
            container.appendChild(messageElement);
        });

        this.scrollToBottom();
    }

    createMessageElement(message) {
        const messageElement = document.createElement('div');
        messageElement.className = `message ${message.role}`;
        messageElement.setAttribute('data-message-id', message.id || Date.now());
        
        const avatar = message.role === 'user' ? '👤' : '🤖';
        const avatarBg = message.role === 'user' ? '#10a37f' : '#8b5cf6';
        
        // Create action buttons only for assistant messages
        const actionButtons = message.role === 'assistant' ? `
            <div class="message-actions">
                <button class="action-btn copy-btn" title="Copy to markdown">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/>
                    </svg>
                    Copia
                </button>
                <button class="action-btn regenerate-btn" title="Regenerate response">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-2.97 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/>
                    </svg>
                    Rigenera
                </button>
                <button class="action-btn like-btn" title="like">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M1 21h4V9H1v12zm22-11c0-1.1-.9-2-2-2h-6.31l.95-4.57.03-.32c0-.41-.17-.79-.44-1.06L14.17 1 7.59 7.59C7.22 7.95 7 8.45 7 9v10c0 1.1.9 2 2 2h9c.83 0 1.54-.5 1.84-1.22l3.02-7.05c.09-.23.14-.47.14-.73v-2z"/>
                    </svg>
                    Like
                </button>
                <button class="action-btn dislike-btn" title="Unlike">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M15 3H6c-.83 0-1.54.5-1.84 1.22l-3.02 7.05c-.09.23-.14.47-.14.73v2c0 1.1.9 2 2 2h6.31l-.95 4.57-.03.32c0 .41.17.79.44 1.06L9.83 23l6.59-6.59c.36-.36.58-.86.58-1.41V5c0-1.1-.9-2-2-2zm4 0v12h4V3h-4z"/>
                    </svg>
                    Dislike
                </button>
                <button class="action-btn share-btn" title="Share">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7c.05-.23.09-.46.09-.7s-.04-.47-.09-.7l7.05-4.11c.54.5 1.25.81 2.04.81 1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3c0 .24.04.47.09.7L8.04 9.81C7.5 9.31 6.79 9 6 9c-1.66 0-3 1.34-3 3s1.34 3 3 3c.79 0 1.5-.31 2.04-.81l7.12 4.16c-.05.21-.08.43-.08.65 0 1.61 1.31 2.92 2.92 2.92 1.61 0 2.92-1.31 2.92-2.92s-1.31-2.92-2.92-2.92z"/>
                    </svg>
                    Condividi
                </button>
            </div>
        ` : '';

        messageElement.innerHTML = `
            <div class="message-avatar" style="background-color: ${avatarBg}">${avatar}</div>
            <div class="message-content-wrapper">
                <div class="message-content">${this.formatMessage(message.content)}</div>
                ${actionButtons}
            </div>
        `;
        
        // Add event listeners for buttons
        if (message.role === 'assistant') {
            const copyBtn = messageElement.querySelector('.copy-btn');
            const regenerateBtn = messageElement.querySelector('.regenerate-btn');
            const likeBtn = messageElement.querySelector('.like-btn');
            const dislikeBtn = messageElement.querySelector('.dislike-btn');
            const shareBtn = messageElement.querySelector('.share-btn');
            
            copyBtn.addEventListener('click', (e) => {
                const messageElement = e.target.closest('.message');
                const messageId = messageElement.getAttribute('data-message-id');
                
                let contentToCopy = '';
                
                // First try with the data-content attribute
                const dataContent = messageElement.getAttribute('data-content');
                if (dataContent && dataContent.trim() !== '') {
                    contentToCopy = dataContent;
                } else {
                    // Fallback: Extract from DOM
                    const messageContent = messageElement.querySelector('.message-content');
                    contentToCopy = messageContent.textContent || messageContent.innerText || '';
                    contentToCopy = contentToCopy.replace(/\n\s*\n/g, '\n\n').trim();
                }
                
                // If still empty, use the original message object
                if (!contentToCopy && message.content) {
                    contentToCopy = message.content;
                }
                
                console.log('Contenuto da copiare:', contentToCopy);
                this.copyMessage(contentToCopy);
            });
            
            regenerateBtn.addEventListener('click', () => this.regenerateMessage(message));
            likeBtn.addEventListener('click', (e) => this.likeMessage(e, message));
            dislikeBtn.addEventListener('click', (e) => this.dislikeMessage(e, message));
            shareBtn.addEventListener('click', () => this.shareMessage(message));
        }
        
        // Initialize data-content with the current content
        messageElement.setAttribute('data-content', message.content || '');
        
        return messageElement;
    }

    // Copy the message in markdown format
    async copyMessage(content) {
        try {
            await navigator.clipboard.writeText(content);
            this.showError('Message copied to clipboard!', 'success');
        } catch (err) {
            console.error('Error while copying: ', err);
            // Fallback for older browsers
            const textArea = document.createElement('textarea');
            textArea.value = content;
            document.body.appendChild(textArea);
            textArea.select();
            document.execCommand('copy');
            document.body.removeChild(textArea);
            this.showError('Message copied to clipboard!', 'success');
        }
    }

    // Regenerate the response
    async regenerateMessage(message) {
        if (this.isLoading) return;
        
        // Find the last user message before this message
        const messagesContainer = document.getElementById('messagesContainer');
        const messages = messagesContainer.querySelectorAll('.message');
        let lastUserMessage = null;
        
        for (let i = 0; i < messages.length; i++) {
            const msgElement = messages[i];
            if (msgElement.classList.contains('user')) {
                lastUserMessage = msgElement;
            }
            if (msgElement.getAttribute('data-message-id') == message.id) {
                break;
            }
        }
        
        if (!lastUserMessage) {
            this.showError('Unable to find user message to regenerate');
            return;
        }
        
        const userMessageContent = lastUserMessage.querySelector('.message-content').textContent;
        
        // Remove all messages starting from that user
        let remove = false;
        Array.from(messages).forEach(msg => {
            if (msg === lastUserMessage) remove = true;
            if (remove) msg.remove();
        });
        
        // Resend the message
        this.currentChatId = null; // Create a new chat
        await this.sendSpecificMessage(userMessageContent);
    }

    // I like
    likeMessage(event, message) {
        const btn = event.target.closest('.like-btn');
        btn.classList.toggle('active');
        btn.style.background = btn.classList.contains('active') ? '#10a37f' : '';
        btn.style.color = btn.classList.contains('active') ? 'white' : '';
        
        // Disable dislike if it is active
        const dislikeBtn = btn.parentElement.querySelector('.dislike-btn');
        if (dislikeBtn.classList.contains('active')) {
            dislikeBtn.classList.remove('active');
            dislikeBtn.style.background = '';
            dislikeBtn.style.color = '';
        }
        
        console.log('Like by message:', message.id);
    }

    // I don't like
    dislikeMessage(event, message) {
        const btn = event.target.closest('.dislike-btn');
        btn.classList.toggle('active');
        btn.style.background = btn.classList.contains('active') ? '#ef4444' : '';
        btn.style.color = btn.classList.contains('active') ? 'white' : '';
        
        // Disable like if it is active
        const likeBtn = btn.parentElement.querySelector('.like-btn');
        if (likeBtn.classList.contains('active')) {
            likeBtn.classList.remove('active');
            likeBtn.style.background = '';
            likeBtn.style.color = '';
        }
        
        console.log('Dislike by message:', message.id);
    }

    // Share
    async shareMessage(message) {
        try {
            const shareContent = message.content || '';
            
            if (!shareContent.trim()) {
                this.showError('No content to share');
                return;
            }

            const truncatedContent = shareContent.length > 1000 
                ? shareContent.substring(0, 1000) + '...' 
                : shareContent;

            this.showShareMenu(message, truncatedContent);
            
        } catch (error) {
            console.error('Error while sharing:', error);
            await this.copyMessage(message.content || '');
            this.showError('Content copied to clipboard!', 'success');
        }
    }

    // Show a custom sharing menu
    showShareMenu(message, content) {
        const shareMenu = document.createElement('div');
        shareMenu.className = 'share-menu';
        shareMenu.innerHTML = `
            <div class="share-menu-content">
                <div class="share-menu-header">
                    <h3>Share message</h3>
                    <button class="close-share-menu">×</button>
                </div>
                <div class="share-options">
                    <button class="share-option" data-action="copy">
                        <div class="share-icon">📋</div>
                        <div class="share-text">
                            <strong>Copy text</strong>
                            <span>Copy text to clipboard</span>
                        </div>
                    </button>
                    <button class="share-option" data-action="share-api">
                        <div class="share-icon">📤</div>
                        <div class="share-text">
                            <strong>Share with apps</strong>
                            <span>Share via other apps</span>
                        </div>
                    </button>
                    <button class="share-option" data-action="download">
                        <div class="share-icon">📥</div>
                        <div class="share-text">
                            <strong>Download as file</strong>
                            <span>Save as text file</span>
                        </div>
                    </button>
                </div>
                <div class="share-preview">
                    <label>Preview:</label>
                    <div class="preview-content">${this.escapeHtml(content)}</div>
                </div>
            </div>
        `;

        shareMenu.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        `;

        const menuContent = shareMenu.querySelector('.share-menu-content');
        menuContent.style.cssText = `
            background: white;
            padding: 20px;
            border-radius: 8px;
            max-width: 500px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
        `;

        document.body.appendChild(shareMenu);

        shareMenu.querySelector('.close-share-menu').addEventListener('click', () => {
            document.body.removeChild(shareMenu);
        });

        shareMenu.addEventListener('click', (e) => {
            if (e.target === shareMenu) {
                document.body.removeChild(shareMenu);
            }
        });

        shareMenu.querySelectorAll('.share-option').forEach(option => {
            option.addEventListener('click', async (e) => {
                e.preventDefault();
                const action = option.getAttribute('data-action');
                
                switch (action) {
                    case 'copy':
                        await this.copyMessage(content);
                        this.showError('Text copied to clipboard!', 'success');
                        break;
                        
                    case 'share-api':
                        if (navigator.share) {
                            try {
                                await navigator.share({
                                    title: 'Message from Ollama Chat',
                                    text: content,
                                    url: window.location.href
                                });
                                this.showError('Shared content!', 'success');
                            } catch (shareError) {
                                if (shareError.name !== 'AbortError') {
                                    await this.copyMessage(content);
                                    this.showError('content copied to clipboard!', 'success');
                                }
                            }
                        } else {
                            await this.copyMessage(content);
                            this.showError('Sharing not supported - text copied!', 'success');
                        }
                        break;
                        
                    case 'download':
                        this.downloadMessage(content, 'messaggio-ollama.txt');
                        this.showError('Message downloaded!', 'success');
                        break;
                }
                
                document.body.removeChild(shareMenu);
            });
        });
    }

    // Download the message as a file
    downloadMessage(content, filename = 'messaggio-ollama.txt') {
        const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    formatMessage(content) {
        if (!content) return '';
        
        let formatted;
        
        if (typeof marked !== 'undefined') {
            try {
                formatted = marked.parse(content);
            } catch (error) {
                console.error('Error parsing markdown with marked.js:', error);
                formatted = this.basicMarkdownFormat(content);
            }
        } else {
            console.warn('Marked.js not available, using basic formatting');
            formatted = this.basicMarkdownFormat(content);
        }
        
        return formatted;
    }

    basicMarkdownFormat(content) {
        let formatted = this.escapeHtml(content);
        
        formatted = formatted.replace(/```(\w+)?\n([\s\S]*?)```/g, (match, language, code) => {
            const lang = language ? language.toUpperCase() : 'TEXT';
            return `<pre data-language="${lang}">${this.escapeHtml(code.trim())}</pre>`;
        });
        
        formatted = formatted.replace(/`([^`]+)`/g, '<code>$1</code>');
        formatted = formatted.replace(/\n/g, '<br>');
        
        return formatted;
    }

    scrollToBottom() {
        const container = document.getElementById('messagesContainer');
        if (container) {
            container.scrollTop = container.scrollHeight;
        }
    }

    smoothScrollToBottom() {
        const container = document.getElementById('messagesContainer');
        if (container) {
            container.scrollTo({
                top: container.scrollHeight,
                behavior: 'smooth'
            });
        }
    }

    async sendSpecificMessage(messageContent) {
        const model = document.getElementById('modelSelect').value;
        
        if (!model) {
            this.showError('Select a template before regenerating.');
            return;
        }

        this.isLoading = true;
        this.setLoadingState(true);

        this.addMessage('user', messageContent);

        const typingIndicator = this.showTypingIndicator();

        try {
            console.log('=== MESSAGE REGENERATION ===');
            console.log('Model:', model);
            console.log('Message:', messageContent);
            console.log('Chat ID:', this.currentChatId);

            const response = await fetch('api/messages.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    message: messageContent,
                    chat_id: this.currentChatId,
                    model: model
                })
            });

            console.log('Response status regeneration:', response.status);

            if (!response.ok) {
                const errorText = await response.text();
                console.error('Regeneration response error:', errorText);
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            if (!response.body) {
                throw new Error('The server does not support streaming');
            }

            typingIndicator.remove();
            
            const assistantMessageElement = this.addMessage('assistant', '');
            let responseContent = '';
            let buffer = '';

            const reader = response.body.getReader();
            const decoder = new TextDecoder('utf-8');
            
            console.log('Start reading regeneration stream...');

            while (true) {
                const { done, value } = await reader.read();
                
                if (done) {
                    console.log('Regeneration stream completed');
                    break;
                }

                buffer += decoder.decode(value, { stream: true });
                
                const lines = buffer.split('\n');
                buffer = lines.pop() || '';
                
                for (const line of lines) {
                    if (line.trim() === '') continue;
                    
                    console.log('Processing line regeneration:', line);
                    
                    if (line.startsWith('data: ')) {
                        try {
                            const data = JSON.parse(line.slice(6));
                            
                            if (data.content) {
                                responseContent += data.content;
                                
                                assistantMessageElement.querySelector('.message-content').innerHTML = 
                                    this.formatMessage(responseContent);
                                
                                assistantMessageElement.setAttribute('data-content', responseContent);
                                
                                enhanceCodeBlocks();
                                this.smoothScrollToBottom();
                            }
                            
                            if (data.error) {
                                throw new Error(data.error);
                            }
                            
                            if (data.done) {
                                console.log('Stream regeneration completed with done flag');
                            }
                        } catch (e) {
                            console.warn('JSON parsing error regeneration:', e, 'Line:', line);
                        }
                    }
                }
            }

            console.log('=== REGENERATION COMPLETED ===');

            setTimeout(() => {
                enhanceCodeBlocks();
            }, 100);

            this.scrollToBottom();
            await this.loadChats();

        } catch (error) {
            console.error('=== REGENERATION ERROR ===', error);
            typingIndicator.remove();
            
            const errorMessage = this.addMessage('assistant', '');
            errorMessage.querySelector('.message-content').innerHTML = 
                '<div style="color: #ef4444;">Error during regeneration: ' + error.message + '</div>';
                
            this.showError('Error during regeneration: ' + error.message);
        } finally {
            this.isLoading = false;
            this.setLoadingState(false);
            document.getElementById('messageInput').focus();
        }
    }

    async sendMessage() {
        if (this.isLoading) return;

        const messageInput = document.getElementById('messageInput');
        let message = messageInput.value.trim();
        const model = document.getElementById('modelSelect').value;

        // If there is no message but there are files, create a default message
        if (!message && this.attachedFiles.length > 0) {
            const fileTypes = this.attachedFiles.map(f => {
                if (f.type === 'application/pdf') return 'PDF';
                if (f.type.includes('document')) return 'document';
                if (f.type.includes('sheet')) return 'spreadsheet';
                if (f.type.includes('image')) return 'image';
                return 'file';
            });
            
            const uniqueTypes = [...new Set(fileTypes)];
            message = `Analyze the ${this.attachedFiles.length} ${uniqueTypes.join('/')} attachments`;
        }

        if (!message && this.attachedFiles.length === 0) {
            this.showError('Enter a message or attach files.');
            return;
        }

        if (!model) {
            this.showError('Select a model before sending the message.');
            return;
        }

        this.isLoading = true;
        this.setLoadingState(true);

        try {
            // Read the contents of all attached files
            const fileContents = [];
            let hasReadableContent = false;
            
            for (let fileData of this.attachedFiles) {
                try {
                    const content = await this.readFileContent(fileData.file);
                    fileContents.push({
                        name: fileData.name,
                        type: fileData.type,
                        content: content,
                        readable: this.isContentReadable(fileData.type)
                    });
                    
                    // Check if at least one file has readable content
                    if (this.isContentReadable(fileData.type) && !content.includes('cannot be extracted')) {
                        hasReadableContent = true;
                    }
                    
                } catch (error) {
                    console.error(`File reading error ${fileData.name}:`, error);
                    // Even if you get an error, add a file description
                    fileContents.push({
                        name: fileData.name,
                        type: fileData.type,
                        content: `[File: ${fileData.name} - Unable to read content]`,
                        readable: false
                    });
                }
            }

            // Build the final prompt
            let fullMessage = '';
            
            if (fileContents.length > 0) {
                const fileContext = this.buildFileContext(fileContents, hasReadableContent);
                fullMessage = fileContext + (message ? `\n\n${message}` : '');
            } else {
                fullMessage = message;
            }

            // Add user message with file indication
            const userMessageContent = message || `Analyze the ${this.attachedFiles.length} attached files`;
            this.addMessage('user', userMessageContent);

            // Add files to user message
            if (this.attachedFiles.length > 0) {
                this.addFilesToMessage(this.attachedFiles);
            }

            messageInput.value = '';
            this.autoResizeTextarea(messageInput);
            this.clearAllFiles();

            const typingIndicator = this.showTypingIndicator();

            console.log('=== SEND MESSAGE WITH FILE ===');
            console.log('Model:', model);
            console.log('Complete message:', fullMessage);
            console.log('Attached files:', this.attachedFiles.length);

            const response = await fetch('api/messages.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    message: fullMessage,
                    chat_id: this.currentChatId,
                    model: model,
                    files: fileContents
                })
            });

            console.log('Response status:', response.status);

            if (!response.ok) {
                const errorText = await response.text();
                console.error('Error response:', errorText);
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            if (!response.body) {
                throw new Error('The server does not support streaming');
            }

            typingIndicator.remove();
            
            const assistantMessageElement = this.addMessage('assistant', '');
            let responseContent = '';
            let buffer = '';

            const reader = response.body.getReader();
            const decoder = new TextDecoder('utf-8');
            
            console.log('Start reading stream...');

            while (true) {
                const { done, value } = await reader.read();
                
                if (done) {
                    console.log('Stream completed');
                    break;
                }

                buffer += decoder.decode(value, { stream: true });
                
                const lines = buffer.split('\n');
                buffer = lines.pop() || '';
                
                for (const line of lines) {
                    if (line.trim() === '') continue;
                    
                    if (line.startsWith('data: ')) {
                        try {
                            const data = JSON.parse(line.slice(6));
                            
                            if (data.content) {
                                responseContent += data.content;
                                
                                assistantMessageElement.querySelector('.message-content').innerHTML = 
                                    this.formatMessage(responseContent);
                                
                                assistantMessageElement.setAttribute('data-content', responseContent);
                                
                                enhanceCodeBlocks();
                                this.smoothScrollToBottom();
                            }
                            
                            if (data.error) {
                                throw new Error(data.error);
                            }
                        } catch (e) {
                            console.warn('JSON parsing error:', e, 'Line:', line);
                        }
                    }
                }
            }

            console.log('=== MESSAGE COMPLETE ===');

            setTimeout(() => {
                enhanceCodeBlocks();
            }, 100);

            this.scrollToBottom();
            await this.loadChats();

        } catch (error) {
            console.error('=== ERROR SENDING MESSAGE ===', error);
            const typingIndicator = document.querySelector('.typing-indicator');
            if (typingIndicator) {
                typingIndicator.remove();
            }
            
            const errorMessage = this.addMessage('assistant', '');
            errorMessage.querySelector('.message-content').innerHTML = 
                '<div style="color: #ef4444;">Error: ' + error.message + '</div>';
                
            this.showError('Error sending: ' + error.message);
        } finally {
            this.isLoading = false;
            this.setLoadingState(false);
            messageInput.focus();
        }
    }

    addMessage(role, content) {
        const container = document.getElementById('messagesContainer');
        
        if (container.querySelector('.message') === null && 
            !container.querySelector('.typing-indicator')) {
            container.innerHTML = '';
        }

        const message = {
            role: role,
            content: content,
            id: Date.now()
        };
        
        const messageElement = this.createMessageElement(message);
        container.appendChild(messageElement);
        
        this.scrollToBottom();
        messageElement.setAttribute('data-content', content);
        
        return messageElement;
    }

    showTypingIndicator() {
        const container = document.getElementById('messagesContainer');
        const indicator = document.createElement('div');
        indicator.className = 'message assistant';
        indicator.innerHTML = `
            <div class="message-avatar" style="background-color: #8b5cf6">🤖</div>
            <div class="message-content">
                <div class="typing-indicator">
                    <div class="typing-dot"></div>
                    <div class="typing-dot"></div>
                    <div class="typing-dot"></div>
                </div>
            </div>
        `;
        container.appendChild(indicator);
        this.scrollToBottom();
        return indicator;
    }

    setLoadingState(loading) {
        const sendBtn = document.getElementById('sendBtn');
        const messageInput = document.getElementById('messageInput');
        
        if (loading) {
            sendBtn.disabled = true;
            messageInput.disabled = true;
            document.body.classList.add('loading');
        } else {
            sendBtn.disabled = false;
            messageInput.disabled = false;
            document.body.classList.remove('loading');
        }
    }

    setupEventListeners() {
        document.getElementById('newChatBtn').addEventListener('click', () => {
            this.createNewChat();
        });

        document.getElementById('messageForm').addEventListener('submit', (e) => {
            e.preventDefault();
            this.sendMessage();
        });

        document.getElementById('messageInput').addEventListener('input', (e) => {
            this.autoResizeTextarea(e.target);
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && e.ctrlKey) {
                e.preventDefault();
                this.sendMessage();
            }
        });
    }

    setupAutoResize() {
        const textarea = document.getElementById('messageInput');
        this.autoResizeTextarea(textarea);
    }

    autoResizeTextarea(textarea) {
        textarea.style.height = 'auto';
        textarea.style.height = Math.min(textarea.scrollHeight, 200) + 'px';
    }

    async deleteChat(chatId) {
        if (!confirm('Are you sure you want to delete this chat? This action cannot be undone..')) {
            return;
        }

        try {
            console.log('Attempt to delete chat:', chatId);
            
            const response = await fetch(`api/messages.php?chat_id=${chatId}`, {
                method: 'DELETE'
            });

            console.log('Deletion status:', response.status);
            
            if (!response.ok) {
                const errorData = await response.json();
                throw new Error(errorData.error || `HTTP error! status: ${response.status}`);
            }

            const result = await response.json();
            console.log('Response deletion:', result);

            if (this.currentChatId === chatId) {
                this.currentChatId = null;
                document.getElementById('messagesContainer').innerHTML = this.createWelcomeMessage();
            }

            await this.loadChats();
            
            this.showError('Chat successfully deleted', 'success');
            
        } catch (error) {
            console.error('Chat deletion error:', error);
            this.showError('Unable to delete chat: ' + error.message);
        }
    }

    showError(message, type = 'error') {
        const toast = document.createElement('div');
        const backgroundColor = type === 'success' ? '#10a37f' : '#ef4444';
        
        toast.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            background-color: ${backgroundColor};
            color: white;
            padding: 12px 16px;
            border-radius: 6px;
            z-index: 1000;
            font-size: 14px;
            max-width: 300px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        `;
        toast.textContent = message;
        document.body.appendChild(toast);
        
        setTimeout(() => {
            toast.remove();
        }, 5000);
    }

    escapeHtml(unsafe) {
        return unsafe
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    // Attachment file management
    setupFileAttachments() {
        this.attachFileBtn = document.getElementById('attachFileBtn');
        this.fileInput = document.getElementById('fileInput');
        this.attachedFilesContainer = document.getElementById('attachedFiles');
        this.attachedFilesList = document.getElementById('attachedFilesList');
        this.clearFilesBtn = document.getElementById('clearFilesBtn');

        if (!this.attachFileBtn || !this.fileInput) {
            console.warn('Items for attaching files not found');
            return;
        }

        this.attachFileBtn.addEventListener('click', () => {
            this.fileInput.click();
        });

        this.fileInput.addEventListener('change', (e) => {
            this.handleFileSelection(e.target.files);
            e.target.value = '';
        });

        if (this.clearFilesBtn) {
            this.clearFilesBtn.addEventListener('click', () => {
                this.clearAllFiles();
            });
        }

        this.setupDragAndDrop();
    }

    setupDragAndDrop() {
        const dropZone = document.querySelector('.input-container');
        if (!dropZone) return;

        dropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropZone.classList.add('drag-over');
        });

        dropZone.addEventListener('dragleave', (e) => {
            e.preventDefault();
            dropZone.classList.remove('drag-over');
        });

        dropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropZone.classList.remove('drag-over');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                this.handleFileSelection(files);
            }
        });
    }

    handleFileSelection(files) {
        for (let file of files) {
            if (file.size > this.maxFileSize) {
                this.showError(`The file "${file.name}" It's too big. Maximum size: 10MB`);
                continue;
            }

            if (this.attachedFiles.some(f => f.name === file.name && f.size === file.size)) {
                this.showError(`The file "${file.name}" has already been attached`);
                continue;
            }

            this.addFile(file);
        }

        this.updateAttachedFilesUI();
    }

    addFile(file) {
        const fileId = Date.now() + Math.random().toString(36).substr(2, 9);
        
        const fileData = {
            id: fileId,
            file: file,
            name: file.name,
            size: file.size,
            type: file.type,
            lastModified: file.lastModified
        };

        this.attachedFiles.push(fileData);
        return fileId;
    }

    removeFile(fileId) {
        this.attachedFiles = this.attachedFiles.filter(f => f.id !== fileId);
        this.updateAttachedFilesUI();
    }

    clearAllFiles() {
        this.attachedFiles = [];
        this.updateAttachedFilesUI();
    }

    updateAttachedFilesUI() {
        if (!this.attachedFilesContainer || !this.attachedFilesList) return;

        if (this.attachedFiles.length === 0) {
            this.attachedFilesContainer.style.display = 'none';
            return;
        }

        this.attachedFilesContainer.style.display = 'block';
        this.attachedFilesList.innerHTML = '';

        this.attachedFiles.forEach(fileData => {
            const fileElement = this.createFileElement(fileData);
            this.attachedFilesList.appendChild(fileElement);
        });
    }

    createFileElement(fileData) {
        const fileElement = document.createElement('div');
        fileElement.className = 'file-item';
        
        const fileIcon = this.getFileIcon(fileData.type, fileData.name);
        const fileSize = this.formatFileSize(fileData.size);

        fileElement.innerHTML = `
            <div class="file-icon">${fileIcon}</div>
            <div class="file-info">
                <div class="file-name" title="${this.escapeHtml(fileData.name)}">${this.escapeHtml(fileData.name)}</div>
                <div class="file-size">${fileSize}</div>
            </div>
            <button type="button" class="remove-file-btn" data-file-id="${fileData.id}" title="Remove files">×</button>
        `;

        fileElement.querySelector('.remove-file-btn').addEventListener('click', () => {
            this.removeFile(fileData.id);
        });

        return fileElement;
    }

    getFileIcon(mimeType, fileName) {
        const extension = fileName.split('.').pop().toLowerCase();
        
        const icons = {
            'pdf': '📄',
            'doc': '📝',
            'docx': '📝',
            'txt': '📄',
            'rtf': '📄',
            'xls': '📊',
            'xlsx': '📊',
            'csv': '📊',
            'js': '📜',
            'html': '📜',
            'css': '📜',
            'php': '📜',
            'py': '📜',
            'java': '📜',
            'cpp': '📜',
            'c': '📜',
            'json': '📜',
            'xml': '📜',
            'md': '📜',
            'jpg': '🖼️',
            'jpeg': '🖼️',
            'png': '🖼️',
            'gif': '🖼️',
            'webp': '🖼️',
            'svg': '🖼️',
            'default': '📎'
        };

        return icons[extension] || icons.default;
    }

    formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    // Method for reading file contents - IMPROVED VERSION
    async readFileContent(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            
            reader.onload = (e) => resolve(e.target.result);
            reader.onerror = (e) => reject(new Error('Unable to read the file'));
            
            // Specific management for different file types
            if (file.type.startsWith('text/') || 
                ['application/json', 'application/xml', 'application/javascript'].includes(file.type) ||
                this.isCodeFile(file.name)) {
                // Text and code files
                reader.readAsText(file);
            } else if (file.type.startsWith('image/')) {
                // Images
                reader.readAsDataURL(file);
            } else if (file.type === 'application/pdf') {
                // PDF - we can't read the content directly, so we use a description
                resolve(`[File PDF: ${file.name} - The content cannot be extracted directly]`);
            } else if (file.type.includes('document') || 
                       file.type.includes('sheet') || 
                       file.type.includes('presentation')) {
                // Office documents - we can't read their contents
                resolve(`[File document: ${file.name} - The content cannot be extracted directly]`);
            } else {
                // Other unsupported file types
                resolve(`[File: ${file.name} (${file.type}) - Unsupported file type for content extraction]`);
            }
        });
    }

    // Check if the file type has readable content
    isContentReadable(fileType) {
        const readableTypes = [
            'text/',
            'application/json',
            'application/xml',
            'application/javascript',
            'application/x-httpd-php',
            'text/x-python',
            'text/x-java',
            'text/x-c',
            'text/x-c++',
            'text/markdown'
        ];
        
        return readableTypes.some(type => fileType.includes(type)) || this.isCodeFileByType(fileType);
    }

    // Check if it is a code file based on the MIME type
    isCodeFileByType(fileType) {
        const codeMimeTypes = [
            'application/javascript',
            'application/x-httpd-php',
            'text/x-python',
            'text/x-java',
            'text/x-c',
            'text/x-c++',
            'text/html',
            'text/css',
            'application/json',
            'application/xml'
        ];
        
        return codeMimeTypes.includes(fileType);
    }

    isCodeFile(fileName) {
        const codeExtensions = [
            'js', 'html', 'css', 'php', 'py', 'java', 'cpp', 'c', 'h', 'hpp',
            'json', 'xml', 'md', 'txt', 'csv', 'ts', 'jsx', 'tsx', 'vue', 'svelte',
            'rb', 'go', 'rs', 'swift', 'kt', 'scala', 'r', 'm', 'pl', 'sh', 'bash'
        ];
        const extension = fileName.split('.').pop().toLowerCase();
        return codeExtensions.includes(extension);
    }

    // Builds file context for prompt
    buildFileContext(fileContents, hasReadableContent) {
        let context = "Context from attached files:\n\n";
        
        fileContents.forEach((file, index) => {
            context += `=== FILE ${index + 1}: ${file.name} ===\n`;
            
            if (file.readable && !file.content.includes('cannot be extracted')) {
                // Readable content
                if (file.content.length > 8000) {
                    context += file.content.substring(0, 8000) + "\n...[content truncated for length]...\n";
                } else {
                    context += file.content + "\n";
                }
            } else {
                // Content unreadable or unsupported
                if (file.type === 'application/pdf') {
                    context += `[File PDF: ${file.name} - Describe or analyze this PDF document]\n`;
                } else if (file.type.includes('document') || file.type.includes('sheet')) {
                    context += `[Document file: ${file.name} - Describe or analyze this document]\n`;
                } else {
                    context += `[File: ${file.name} - Describe or analyze this file]\n`;
                }
            }
            
            context += `=== END FILE ${index + 1} ===\n\n`;
        });
        
        if (!hasReadableContent) {
            context += "\nNote: Attached files are binary documents (PDF, Word, Excel, etc.). " +
                      "Please review them and provide a description or answer questions related to these documents..\n";
        }
        
        return context;
    }

    // Method to add files to user message
    addFilesToMessage(files) {
        const messagesContainer = document.getElementById('messagesContainer');
        const lastUserMessage = messagesContainer.querySelector('.message.user:last-child');
        
        if (!lastUserMessage) return;

        files.forEach(fileData => {
            const fileElement = document.createElement('div');
            fileElement.className = 'message-file';
            
            let fileContent = '';
            if (fileData.type.startsWith('image/')) {
                fileContent = `
                    <div>File immagine: ${this.escapeHtml(fileData.name)}</div>
                    <div class="file-preview">
                        <img src="" alt="${this.escapeHtml(fileData.name)}" data-file-id="${fileData.id}">
                    </div>
                `;
            } else {
                fileContent = `
                    <div>File: ${this.escapeHtml(fileData.name)}</div>
                    <div class="file-actions">
                        <button class="file-action-btn view-file-btn" data-file-id="${fileData.id}">Preview</button>
                        <button class="file-action-btn download-file-btn" data-file-id="${fileData.id}">Download</button>
                    </div>
                `;
            }

            fileElement.innerHTML = fileContent;
            lastUserMessage.appendChild(fileElement);

            if (fileData.type.startsWith('image/')) {
                this.loadImagePreview(fileData, fileElement);
            }

            this.setupFileActions(fileElement, fileData);
        });
    }

    loadImagePreview(fileData, fileElement) {
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = fileElement.querySelector('img');
            img.src = e.target.result;
        };
        reader.readAsDataURL(fileData.file);
    }

    setupFileActions(fileElement, fileData) {
        const viewBtn = fileElement.querySelector('.view-file-btn');
        const downloadBtn = fileElement.querySelector('.download-file-btn');

        if (viewBtn) {
            viewBtn.addEventListener('click', () => {
                this.viewFile(fileData);
            });
        }

        if (downloadBtn) {
            downloadBtn.addEventListener('click', () => {
                this.downloadFile(fileData);
            });
        }
    }

    viewFile(fileData) {
        if (fileData.type.startsWith('text/') || this.isCodeFile(fileData.name)) {
            this.showFilePreview(fileData);
        } else if (fileData.type.startsWith('image/')) {
            this.showImagePreview(fileData);
        } else {
            this.downloadFile(fileData);
        }
    }

    showFilePreview(fileData) {
        const preview = window.open('', '_blank');
        preview.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Preview: ${this.escapeHtml(fileData.name)}</title>
                <style>
                    body { font-family: Arial, sans-serif; padding: 20px; background: #f5f5f5; }
                    .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                    pre { white-space: pre-wrap; word-break: break-word; background: #f8f9fa; padding: 15px; border-radius: 4px; border: 1px solid #e5e7eb; }
                </style>
            </head>
            <body>
                <div class="container">
                    <h2>${this.escapeHtml(fileData.name)}</h2>
                    <pre id="content"></pre>
                </div>
                <script>
                    // The content will be loaded later
                </script>
            </body>
            </html>
        `);

        this.readFileContent(fileData.file).then(content => {
            preview.document.getElementById('content').textContent = content;
        });
    }

    showImagePreview(fileData) {
        const preview = window.open('', '_blank');
        this.readFileContent(fileData.file).then(content => {
            preview.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Preview: ${this.escapeHtml(fileData.name)}</title>
                    <style>
                        body { display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; background: #f5f5f5; }
                        img { max-width: 90vw; max-height: 90vh; object-fit: contain; }
                    </style>
                </head>
                <body>
                    <img src="${content}" alt="${this.escapeHtml(fileData.name)}">
                </body>
                </html>
            `);
        });
    }

    downloadFile(fileData) {
        const url = URL.createObjectURL(fileData.file);
        const a = document.createElement('a');
        a.href = url;
        a.download = fileData.name;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }
}

// Initialize app when DOM is ready
document.addEventListener('DOMContentLoaded', async () => {
    console.log('DOM loaded, initializing...');
    
    // Set up Marked.js immediately
    configureMarked();
    
    // Initialize existing code blocks
    setTimeout(() => {
        enhanceCodeBlocks();
    }, 100);
    
    try {
        // If we are on a page with chat functionality (index.php)
        if (document.getElementById('messageForm')) {
            console.log('Initializing OllamaWebUI for index.php');
            const app = new OllamaWebUI();
            await app.initialize();
        } 
        // If we are on a page with a sidebar but without chat (settings.php)
        else if (document.getElementById('sidebar') && document.getElementById('sidebarToggle')) {
            console.log('Initializing SidebarManager for settings.php');
            new SidebarManager();
        } else {
            console.log('No specific initialization required');
        }
    } catch (error) {
        console.error('Error during initialization:', error);
    }
});
