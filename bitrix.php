<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Связь Лид ↔ Сделка</title>
  <style>
    * { box-sizing: border-box; }
    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      padding: 16px;
      margin: 0;
      background: #fff;
      color: #333;
      font-size: 14px;
    }
    .card {
      border: 1px solid #e0e0e0;
      border-radius: 8px;
      padding: 16px;
      margin-bottom: 12px;
      background: #fafafa;
    }
    .card h3 {
      margin: 0 0 8px 0;
      font-size: 15px;
      color: #2f71b4;
    }
    .item {
      display: flex;
      justify-content: space-between;
      padding: 6px 0;
      border-bottom: 1px dashed #eee;
    }
    .item:last-child { border-bottom: none; }
    .label { color: #666; }
    .value { font-weight: 500; }
    .link {
      color: #00a8e1;
      text-decoration: none;
      cursor: pointer;
    }
    .link:hover { text-decoration: underline; }
    .empty { color: #999; font-style: italic; }
    .error { color: #c00; background: #ffe6e6; padding: 8px; border-radius: 4px; }
    .loader { color: #666; }
    .badge {
      display: inline-block;
      padding: 2px 8px;
      background: #00a8e1;
      color: white;
      border-radius: 12px;
      font-size: 11px;
      margin-left: 6px;
    }
  </style>
</head>
<body>
  <div id="app">
    <div class="loader">⏳ Определение контекста...</div>
  </div>

  <script>
    // ============================================
    // 🚀 Инициализация приложения
    // ============================================
    BX24.init(function() {
      console.log('✅ BX24 готов');
      
      // Получаем информацию о месте размещения (контекст)
      BX24.placement.info(function(info) {
        console.log('📍 Placement info:', info);
        
        const app = document.getElementById('app');
        
        // Проверяем, запущено ли приложение в контексте сущности
        if (!info || !info.entityType || !info.entityId) {
          app.innerHTML = '<div class="error">⚠️ Приложение должно быть запущено в карточке Сделки или Лида</div>';
          return;
        }

        const { entityType, entityId } = info;
        
        // Маршрутизация по типу сущности
        if (entityType === 'deal') {
          loadLeadFromDeal(entityId, app);
        } else if (entityType === 'lead') {
          loadDealsFromLead(entityId, app);
        } else {
          app.innerHTML = `<div class="error">❌ Не поддерживаемый тип: <strong>${entityType}</strong><br>
                           Поддерживаются: <code>deal</code>, <code>lead</code></div>`;
        }
      });
    });

    // ============================================
    // 🔗 Сценарий 1: Сделка → Лид (1 к 1)
    // ============================================
    function loadLeadFromDeal(dealId, container) {
      container.innerHTML = '<div class="loader">🔍 Поиск источника-лида...</div>';

      // Получаем данные сделки
      BX24.callMethod('crm.deal.get', { id: dealId }, function(result) {
        if (result.error()) {
          container.innerHTML = `<div class="error">❌ Ошибка загрузки сделки: ${result.error().ex}</div>`;
          return;
        }

        const deal = result.data();
        
        // Ищем поле с идентификатором лида
        // Варианты: ORIGIN_ID, UF_CRM_LEAD_ID, или кастомное поле
        const leadId = deal.ORIGIN_ID || deal.UF_CRM_LEAD_ID || deal.LEAD_ID;
        
        if (!leadId) {
          container.innerHTML = `
            <div class="card">
              <h3>📦 Сделка #${dealId}</h3>
              <div class="item"><span class="label">Название:</span><span class="value">${deal.TITLE || '—'}</span></div>
              <div class="empty" style="margin-top:12px">⚠️ Лид-источник не найден в полях сделки</div>
            </div>
          `;
          return;
        }

        // Загружаем данные лида
        BX24.callMethod('crm.lead.get', { id: leadId }, function(leadResult) {
          if (leadResult.error()) {
            container.innerHTML = `<div class="error">❌ Ошибка загрузки лида #${leadId}: ${leadResult.error().ex}</div>`;
            return;
          }

          const lead = leadResult.data();
          const portal = BX24.getAuth().domain;

          container.innerHTML = `
            <div class="card">
              <h3>📦 Сделка #${dealId} <span class="badge">1:1</span></h3>
              <div class="item"><span class="label">Название:</span><span class="value">${deal.TITLE || '—'}</span></div>
              
              <h3 style="margin-top:16px">🎯 Источник: Лид</h3>
              <div class="item"><span class="label">ID:</span><span class="value">
                <a class="link" href="https://${portal}/crm/lead/show/${leadId}/" target="_blank">#${leadId}</a>
              </span></div>
              <div class="item"><span class="label">Название:</span><span class="value">${lead.TITLE || lead.NAME || '—'}</span></div>
            </div>
          `;
        });
      });
    }

    // ============================================
    // 🔗 Сценарий 2: Лид → Сделки (1 ко многим)
    // ============================================
    function loadDealsFromLead(leadId, container) {
      container.innerHTML = '<div class="loader">🔍 Поиск связанных сделок...</div>';

      // Ищем сделки, где ORIGIN_ID = ID лида
      // Примечание: поле связи может отличаться в вашей конфигурации
      BX24.callMethod('crm.deal.list', {
        filter: { ORIGIN_ID: leadId },
        select: ['ID', 'TITLE', 'DATE_CREATE', 'STAGE_ID'],
        order: { DATE_CREATE: 'DESC' }
      }, function(result) {
        if (result.error()) {
          container.innerHTML = `<div class="error">❌ Ошибка поиска сделок: ${result.error().ex}</div>`;
          return;
        }

        const deals = result.data();
        const portal = BX24.getAuth().domain;

        // Заголовок карточки
        let html = `
          <div class="card">
            <h3>🎯 Лид #${leadId} <span class="badge">${deals.length}</span></h3>
        `;

        if (deals.length === 0) {
          html += `<div class="empty">Сделки из этого лида ещё не созданы</div>`;
        } else {
          html += `<div style="margin:12px 0"><strong>Список сделок:</strong></div>`;
          
          deals.forEach(deal => {
            html += `
              <div class="item">
                <span class="label">
                  <a class="link" href="https://${portal}/crm/deal/show/${deal.ID}/" target="_blank">#${deal.ID}</a>
                </span>
                <span class="value">${deal.TITLE || 'Без названия'}</span>
              </div>
            `;
          });

          // Если есть ещё результаты (пагинация)
          if (result.more()) {
            html += `<div class="empty" style="margin-top:8px">⚠️ Показано ${deals.length}, есть ещё...</div>`;
          }
        }

        html += `</div>`;
        container.innerHTML = html;
      });
    }
  </script>
</body>
</html>