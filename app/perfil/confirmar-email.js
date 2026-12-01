const tipo = document.querySelector('#tipo-confirmacao')?.value
const token = document.querySelector('#token-confirmacao')?.value
history.replaceState(null, '', './confirmar-email.php')

document.querySelector('#confirmar-email')?.addEventListener('click', async (ocorrencia) => {
  const mensagem = document.querySelector('#mensagem-confirmacao')
  ocorrencia.currentTarget.disabled = true
  try {
    const response = await fetch('./processar-confirmacao-email.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
      },
      body: JSON.stringify({ tipo, token })
    })
    const resposta = await response.json()
    mensagem.textContent = resposta.message
    mensagem.dataset.sucesso = resposta.success ? 'true' : 'false'
    mensagem.hidden = false
  } catch (error) {
    console.error(error)
    mensagem.textContent = 'Não foi possível confirmar a alteração.'
    mensagem.dataset.sucesso = 'false'
    mensagem.hidden = false
  } finally {
    ocorrencia.currentTarget.disabled = false
  }
})