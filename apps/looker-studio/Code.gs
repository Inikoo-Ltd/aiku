var AIKU_SEO_API = 'https://app.aiku.io/app/api/seo';
var cc = DataStudioApp.createCommunityConnector();

var TABLES = [
  ['organic', 'Organic registrations, orders and revenue (by day)'],
  ['ranking_history', 'Ranking history (by day)'],
  ['domain_traffic', 'Search traffic, ours and competitors (by month)'],
  ['top_pages', 'Top pages'],
  ['search_queries', 'Search queries'],
  ['search_opportunities', 'Low CTR queries'],
  ['rankings', 'Rankings (latest check)'],
  ['tracked_keywords', 'Tracked keywords (latest)'],
  ['backlinks', 'Backlinks (latest)'],
  ['referring_domains', 'Referring domains (latest)'],
  ['missing_pages', 'Missing pages (latest)'],
  ['audits', 'Audits: scores and figures (by audit)'],
  ['audit_issues', 'Site audit issues (latest audit)']
];

// The tables an SEO site without a shop ("Site: ...") has
var SITE_TABLES = ['audits', 'audit_issues', 'ranking_history', 'rankings', 'tracked_keywords', 'backlinks', 'referring_domains'];

function getAuthType() {
  return cc.newAuthTypeResponse()
    .setAuthType(cc.AuthType.KEY)
    .setHelpUrl('https://app.aiku.io/profile')
    .build();
}

function setCredentials(request) {
  var key = request.key;
  if (fetchAiku_('/shops', key) === null) {
    return {errorCode: 'INVALID_CREDENTIALS'};
  }
  PropertiesService.getUserProperties().setProperty('aiku.key', key);
  return {errorCode: 'NONE'};
}

function isAuthValid() {
  var key = PropertiesService.getUserProperties().getProperty('aiku.key');
  return key !== null && fetchAiku_('/shops', key) !== null;
}

function resetAuth() {
  PropertiesService.getUserProperties().deleteProperty('aiku.key');
}

function isAdminUser() {
  return false;
}

function getConfig() {
  var config = cc.getConfig();

  config.newInfo().setId('help').setText('Pick a shop or a site and a table. Tables marked "latest" show the last check and ignore the report date range. "All shops of" an organisation works with the organic table only. A "Site:" (a website without a shop) has audits, site audit issues, rankings, tracked keywords, ranking history, backlinks and referring domains.');

  var shop = config.newSelectSingle().setId('shop').setName('Shop');
  var shops = requestAiku_('/shops');
  var organisations = {};
  shops.forEach(function (s) {
    organisations[s.organisation_id] = s.organisation;
  });
  Object.keys(organisations).forEach(function (id) {
    shop.addOption(config.newOptionBuilder().setLabel('All shops of ' + organisations[id]).setValue('org-' + id));
  });
  shops.forEach(function (s) {
    shop.addOption(config.newOptionBuilder().setLabel(s.name + ' (' + s.code + ')').setValue(String(s.id)));
  });
  requestAiku_('/sites').forEach(function (site) {
    shop.addOption(config.newOptionBuilder().setLabel('Site: ' + site.domain).setValue('site-' + site.id));
  });

  var table = config.newSelectSingle().setId('table').setName('Table');
  TABLES.forEach(function (t) {
    table.addOption(config.newOptionBuilder().setLabel(t[1]).setValue(t[0]));
  });

  config.setDateRangeRequired(true);
  return config.build();
}

function getSchema(request) {
  var today = Utilities.formatDate(new Date(), 'UTC', 'yyyy-MM-dd');
  return {schema: schemaOf_(fetchTable_(request.configParams, {startDate: today, endDate: today}).fields)};
}

function getData(request) {
  var table = fetchTable_(request.configParams, request.dateRange);
  var wanted = request.fields.map(function (f) { return f.name; });
  var index = wanted.map(function (name) {
    return table.fields.findIndex(function (f) { return f.name === name; });
  });
  var fields = index.map(function (i) { return table.fields[i]; });

  return {
    schema: schemaOf_(fields),
    rows: table.rows.map(function (row) {
      return {values: index.map(function (i) { return row[i]; })};
    })
  };
}

function schemaOf_(fields) {
  var types = cc.FieldType;
  return fields.map(function (f) {
    var isNumber = f.type === 'NUMBER';
    return {
      name: f.name,
      label: f.label,
      dataType: isNumber ? 'NUMBER' : 'STRING',
      semantics: {
        conceptType: isNumber ? 'METRIC' : 'DIMENSION',
        semanticType: f.type === 'YEAR_MONTH_DAY' ? types.YEAR_MONTH_DAY : (isNumber ? types.NUMBER : types.TEXT)
      }
    };
  });
}

function fetchTable_(configParams, dateRange) {
  if (!configParams || !configParams.shop || !configParams.table) {
    cc.newUserError().setText('Choose a shop and a table in the data source settings.').throwException();
  }
  var isOrganisation = configParams.shop.indexOf('org-') === 0;
  var dates = 'from=' + dateRange.startDate + '&to=' + dateRange.endDate;
  if (configParams.shop.indexOf('site-') === 0) {
    if (SITE_TABLES.indexOf(configParams.table) === -1) {
      cc.newUserError().setText('A site without a shop has no data for this table. Pick one of: ' + TABLES.filter(function (t) { return SITE_TABLES.indexOf(t[0]) !== -1; }).map(function (t) { return t[1]; }).join(', ') + '.').throwException();
    }
    return requestAiku_('/sites/' + encodeURIComponent(configParams.shop.substring(5)) + '/' + encodeURIComponent(configParams.table) + '?' + dates);
  }
  if (configParams.table === 'organic') {
    var scope = isOrganisation ? 'organisation=' + configParams.shop.substring(4) : 'shop=' + configParams.shop;
    return requestAiku_('/organic?' + scope + '&' + dates);
  }
  if (isOrganisation) {
    cc.newUserError().setText('This table needs one shop: pick a shop, not "All shops of" an organisation.').throwException();
  }
  return requestAiku_('/shops/' + encodeURIComponent(configParams.shop) + '/' + encodeURIComponent(configParams.table) + '?' + dates);
}

function requestAiku_(path) {
  var response = callAiku_(path, PropertiesService.getUserProperties().getProperty('aiku.key'));
  var code = response.getResponseCode();
  if (code !== 200) {
    var reasons = {
      401: 'Your key is not valid any more: make a new one on your Aiku profile page.',
      403: 'You cannot see SEO for this shop or site in Aiku.',
      404: 'Aiku has no such shop, site or table.'
    };
    var message = reasons[code];
    if (!message) {
      try {
        message = JSON.parse(response.getContentText()).message;
      } catch (e) {
        // not JSON, such as a timeout page
      }
    }
    cc.newUserError().setText('Aiku refused the request (' + code + '). ' + (message || 'Try again later.')).throwException();
  }
  return JSON.parse(response.getContentText());
}

function fetchAiku_(path, key) {
  var response = callAiku_(path, key);
  return response.getResponseCode() === 200 ? JSON.parse(response.getContentText()) : null;
}

function callAiku_(path, key) {
  return UrlFetchApp.fetch(AIKU_SEO_API + path, {
    headers: {Authorization: 'Bearer ' + key, Accept: 'application/json'},
    muteHttpExceptions: true
  });
}
