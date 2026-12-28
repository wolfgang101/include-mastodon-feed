const mastodonFeedCreateElement = function(type, className = null) {
  let element = document.createElement(type);
  if(null !== className) {
    element.className = className;
  }
  return element;
}

// The API returns these fields as plain text, so escape them before they are used as HTML
const mastodonFeedEscapeHtml = function(text) {
  const elem = document.createElement('div');
  elem.textContent = text ?? '';
  return elem.innerHTML;
}

// Only http(s) URLs from the API are used, so a crafted "javascript:" URL can't run code
const mastodonFeedSafeUrl = function(url) {
  if(typeof url !== 'string' || '' === url) {
    return '';
  }
  try {
    const parsed = new URL(url, window.location.href);
    if('http:' === parsed.protocol || 'https:' === parsed.protocol) {
      return url;
    }
  }
  catch(e) {}
  return '';
}

// API HTML (status content, embeds) is cleaned before it is inserted:
// the configured instance might not be a trustworthy Mastodon server
// the sandbox Mastodon itself puts on embeds (e.g. YouTube in preview cards)
const mastodonFeedIframeSandbox = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-forms';

const mastodonFeedSanitizeHtml = function(html, allowIframes = false) {
  if(typeof window.DOMPurify === 'undefined' || !window.DOMPurify.isSupported) {
    // without the sanitizer, fall back to plain text rather than trusting the HTML
    return mastodonFeedEscapeHtml(new DOMParser().parseFromString(html ?? '', 'text/html').body.textContent);
  }
  // keep Mastodon's target="_blank" links (DOMPurify drops "target" by default)
  const config = { ADD_ATTR: ['target'] };
  if(allowIframes) {
    config.ADD_TAGS = ['iframe'];
    config.ADD_ATTR.push('allow', 'allowfullscreen', 'frameborder', 'scrolling');
  }
  const clean = window.DOMPurify.sanitize(html ?? '', config);
  if(!allowIframes) {
    return clean;
  }
  // every embed gets Mastodon's sandbox, whatever the server sent (a <template> parses without loading anything)
  const template = document.createElement('template');
  template.innerHTML = clean;
  template.content.querySelectorAll('iframe').forEach(function(iframe) {
    iframe.setAttribute('sandbox', mastodonFeedIframeSandbox);
  });
  return template.innerHTML;
}

const mastodonFeedEscapeHtmlAttribute = function(text) {
  return String(text ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;');
}

const mastodonFeedCreateElementErrorHint = function(message, url) {
  const hintElem = mastodonFeedCreateElement('p', 'hint');
  hintElem.textContent = message + ' ';
  const linkElem = mastodonFeedCreateElement('a');
  linkElem.href = mastodonFeedSafeUrl(url);
  linkElem.textContent = 'Open on instance';
  hintElem.appendChild(linkElem);
  return hintElem;
}

const mastodonFeedCreateElementAccountLink = function(account) {
  let accountLinkElem = mastodonFeedCreateElement('a');
  accountLinkElem.href = mastodonFeedSafeUrl(account.url);
  accountLinkElem.setAttribute('aria-label', 'Link to Mastodon account of ' + account.display_name);

  let accountImageElem = mastodonFeedCreateElement('img', 'avatar');
  accountImageElem.src = mastodonFeedSafeUrl(account.avatar_static);
  accountImageElem.loading = 'lazy';
  accountImageElem.alt = 'Mastodon avatar image of ' + account.display_name;

  accountLinkElem.addEventListener('mouseover', (event) => {
    accountLinkElem.querySelector('.avatar').src = mastodonFeedSafeUrl(account.avatar);
  });
  accountLinkElem.addEventListener('mouseout', (event) => {
    accountLinkElem.querySelector('.avatar').src = mastodonFeedSafeUrl(account.avatar_static);
  });

  accountLinkElem.appendChild(accountImageElem);
  // inject emojis
  let displayName = mastodonFeedEscapeHtml(account.display_name);
  if(account.emojis.length > 0) {
    account.emojis.forEach(function(emoji) {
      displayName = mastodonFeedInjectEmoji(displayName, emoji);
    });
  }
  accountLinkElem.insertAdjacentHTML('beforeend', ' ' + mastodonFeedSanitizeHtml(displayName));
  return accountLinkElem;
}

const mastodonFeedCreateElementPermalink = function(status, label, ariaLabel) {
  let linkElem = mastodonFeedCreateElement('a');
  linkElem.href = mastodonFeedSafeUrl(status.url);
  linkElem.appendChild(document.createTextNode(label));
  linkElem.setAttribute('aria-label', ariaLabel);
  return linkElem;
}

const mastodonFeedCreateElementMediaAttachments = function(status, options) {
  let attachments = status.media_attachments;
  let mediaWrapperElem = mastodonFeedCreateElement('ol', 'media');
  for(let mediaIndex = 0; mediaIndex < attachments.length; mediaIndex++) {
    let media = attachments[mediaIndex];
    let mediaElem = mastodonFeedCreateElement('li', media.type);
    if('image' == media.type) {
      let mediaElemImgLink = mastodonFeedCreateElement('a');
      let imageUrl = media.url;
      if('full' !== options.images.size && null !== media.preview_url) {
        imageUrl = media.preview_url;
      }
      mediaElemImgLink.href = mastodonFeedSafeUrl(status.url);
      if('image' === options.images.link) {
        mediaElemImgLink.href = mastodonFeedSafeUrl(media.remote_url ?? media.url);
      }
      let mediaElemImgImage = mastodonFeedCreateElement('img');
      mediaElemImgImage.src = mastodonFeedSafeUrl(imageUrl);
      mediaElemImgImage.loading = 'lazy';
      if(null === media.description) {
        mediaElemImgImage.alt = 'Image attachment of Mastodon post';
      }
      else {
        mediaElemImgImage.alt = media.description;
      }
      if(!options.images.preserveImageAspectRatio) {
        mediaElemImgLink.style.backgroundImage = 'url(' + JSON.stringify(mastodonFeedSafeUrl(imageUrl)) + ')';
        mediaElemImgImage.style.width = '100%';
        mediaElemImgImage.style.height = '100%';
        mediaElemImgImage.style.opacity = 0;
      }
      mediaElemImgLink.appendChild(mediaElemImgImage);
      mediaElem.appendChild(mediaElemImgLink);
    }
    else if('gifv' == media.type) {
      let mediaElemGifvLink = mastodonFeedCreateElement('a');
      mediaElemGifvLink.href = mastodonFeedSafeUrl(status.url);
      let mediaElemGifv = mastodonFeedCreateElement('video', 'requiresInteraction');
      if(null === media.remote_url) {
        mediaElemGifv.src = mastodonFeedSafeUrl(media.url);
      }
      else {
        mediaElemGifv.src = mastodonFeedSafeUrl(media.remote_url);
      }
      mediaElemGifv.loop = true;
      mediaElemGifv.muted = 'muted';
      if(null === media.description) {
        mediaElemGifv.alt = 'Video attachment of Mastodon post';
      }
      else {
        mediaElemGifv.alt = media.description;
      }
      mediaElemGifvLink.appendChild(mediaElemGifv);
      mediaElem.appendChild(mediaElemGifvLink);

      mediaElemGifv.addEventListener('mouseover', (event) => {
        mediaElemGifv.play();
      });
      mediaElemGifv.addEventListener('mouseout', (event) => {
        mediaElemGifv.pause();
        mediaElemGifv.currentTime = 0;
      });
    }
    else if('video' == media.type) {
      if(null == media.preview_url || (null == media.remote_url && null == media.url)) {
        mediaElem.replaceChildren(mastodonFeedCreateElementErrorHint('Error loading preview.', status.url));
      }
      else {
        const mediaElemImgLink = mastodonFeedCreateElement('a');
        const imageUrl = media.preview_url;
        mediaElemImgLink.href = mastodonFeedSafeUrl(status.url);
        const mediaElemImgImage = mastodonFeedCreateElement('img');
        mediaElemImgImage.src = mastodonFeedSafeUrl(imageUrl);
        mediaElemImgImage.loading = 'lazy';
        if(null === media.description) {
          mediaElemImgImage.alt = 'Video attachment of Mastodon post';
        }
        else {
          mediaElemImgImage.alt = media.description;
        }
        mediaElemImgLink.addEventListener('click', (event) => {
          event.stopPropagation();
          event.preventDefault();
          const videoElem = mastodonFeedCreateElement('video');
          videoElem.src = mastodonFeedSafeUrl(media.url);
          if(null == media.url) {
            videoElem.src = mastodonFeedSafeUrl(media.remote_url);
          }
          videoElem.controls = true;
          videoElem.autoplay = true;
          videoElem.muted = true;
          videoElem.addEventListener('error', () => {
            mediaElem.replaceChildren(mastodonFeedCreateElementErrorHint('Error loading video.', status.url));
          });
          mediaElem.innerHTML = '';
          mediaElem.appendChild(videoElem);
        });
        mediaElemImgLink.appendChild(mediaElemImgImage);
        mediaElemImgLink.innerHTML += '<br />Click to play video';
        mediaElem.appendChild(mediaElemImgLink);
      }
    }
    else if('audio' == media.type) {
      if(null == media.url && null == media.remote_url) {
        mediaElem.replaceChildren(mastodonFeedCreateElementErrorHint('Error loading audio media.', status.url));
      }
      else {
        const mediaElemAudioWrapper = mastodonFeedCreateElement('div');
        if(null !== media.preview_url) {
          mediaElemAudioWrapper.style.backgroundImage = 'url(' + JSON.stringify(mastodonFeedSafeUrl(media.preview_url)) + ')';
          mediaElemAudioWrapper.classList.add('has-preview');
        }
        const audioElem = mastodonFeedCreateElement('audio');
        audioElem.src = mastodonFeedSafeUrl(media.url);
        if(null == media.url) {
          audioElem.src = mastodonFeedSafeUrl(media.remote_url);
        }
        audioElem.controls = true;
        audioElem.addEventListener('error', () => {
          mediaElem.replaceChildren(mastodonFeedCreateElementErrorHint('Error loading audio media.', status.url));
        });
        mediaElemAudioWrapper.appendChild(audioElem);
        mediaElem.appendChild(mediaElemAudioWrapper);
        if(null !== media.description) {
          const descriptionElem = mastodonFeedCreateElement('p', 'description');
          descriptionElem.textContent = media.description;
          mediaElem.appendChild(descriptionElem);
        }
      }
    }
    else {
      mediaElem.textContent = 'Stripped ' + media.type + ' - only available on instance';
      mediaElem.appendChild(mastodonFeedCreateElement('br'));
      let permalinkElem = mastodonFeedCreateElement('span', 'permalink');
      permalinkElem.appendChild(mastodonFeedCreateElementPermalink(status, options.text.viewOnInstance, 'Link to Mastodon post'));
      mediaElem.appendChild(permalinkElem);
    }
    mediaWrapperElem.appendChild(mediaElem);
  }
  return mediaWrapperElem;
}

const mastodonFeedCreateElementPreviewCard = function(card)  {
  let cardElem = mastodonFeedCreateElement('div', 'card');

  if(null === card.html || card.html.length < 1) {
    let cardElemMeta = mastodonFeedCreateElement('div', 'meta');

    if(null !== card.image) {
      let cardElemImageWrapper = mastodonFeedCreateElement('div', 'image');
      let cardElemImage = mastodonFeedCreateElement('img');
      if(null === card.image_description) {
        cardElemImage.alt = 'Preview image content card';
      }
      else {
        cardElemImage.alt = card.image_description;
      }
      cardElemImage.src = mastodonFeedSafeUrl(card.image);
      cardElemImage.loading = 'lazy';
      cardElemImageWrapper.appendChild(cardElemImage);
      cardElemMeta.appendChild(cardElemImageWrapper);
    }

    let cardElemTitle = mastodonFeedCreateElement('div', 'title');
    cardElemTitle.textContent = card.title;
    cardElemMeta.appendChild(cardElemTitle);

    let cardElemDescription = mastodonFeedCreateElement('div', 'description');
    cardElemDescription.textContent = card.description;
    cardElemMeta.appendChild(cardElemDescription);

    if(card.url === null) {
      cardElem.appendChild(cardElemMeta);
    }
    else {
      let cardElemLink = mastodonFeedCreateElement('a');
      cardElemLink.href = mastodonFeedSafeUrl(card.url);
      cardElemLink.setAttribute('aria-label', 'Link embedded in Mastodon post');
      cardElemLink.appendChild(cardElemMeta);
      cardElem.appendChild(cardElemLink);
    }
  }
  else {
    cardElem.innerHTML = mastodonFeedSanitizeHtml(card.html, true);
  }
  return cardElem;
}

const mastodonFeedCreateElementTimeinfo = function(status, options, url = false) {
  let createdInfo = mastodonFeedCreateElement('span', 'permalink');
  createdInfo.innerHTML = ' ' + options.text.permalinkPre + ' ';
  if(false === url) {
    createdInfo.innerHTML += new Date(status.created_at).toLocaleString(options.localization.date.locale, options.localization.date.options);
  }
  else {
    createdInfo.appendChild(mastodonFeedCreateElementPermalink(status, new Date(status.created_at).toLocaleString(options.localization.date.locale, options.localization.date.options), 'Link to Mastodon post'));
  }
  createdInfo.innerHTML += ' ' + options.text.permalinkPost;
  return createdInfo;
}

const mastodonFeedInjectEmoji = function(string, emoji) {
  // the result is used as HTML, so escape the values that end up in attributes
  const shortcode = mastodonFeedEscapeHtmlAttribute(emoji.shortcode);
  return string.replaceAll(':' + emoji.shortcode + ':', '<img class="emoji" src="' + mastodonFeedEscapeHtmlAttribute(mastodonFeedSafeUrl(emoji.url)) + '" title="' + shortcode + '" />');
}

const mastodonFeedRenderStatuses = function(statuses, rootElem, options) {
  if(statuses.length < 1) {
    rootElem.innerHTML = options.text.noStatuses;
  }
  else {
    for(let i = 0; i < statuses.length; i++) {
      let status = statuses[i];
      let isEdited = (null === status.edited_at ? true : false);
      let isReblog = (null === status.reblog ? false : true);

      let statusElem = mastodonFeedCreateElement('li', 'status');

      // add account meta info
      if(!options.content.hideStatusMeta) {
        let accountElem = mastodonFeedCreateElement('div', 'account');
        if(isReblog) {
          let boosterElem = mastodonFeedCreateElement('span', 'booster');
          boosterElem.appendChild(document.createTextNode( options.text.boosted ));
          accountElem.appendChild(boosterElem);
        }
        accountElem.appendChild(mastodonFeedCreateElementAccountLink(status.account));
        if(!options.content.hideDateTime) {
          accountElem.appendChild(mastodonFeedCreateElementTimeinfo(status, options, (isReblog ? false : status.url)));
        }
        if(null !== status.edited_at) {
          accountElem.innerHTML += ' ' + options.text.edited;
        }
        statusElem.appendChild(accountElem);
      }

      // prepare content rendering
      let showStatus = status;
      if(isReblog) {
        showStatus = status.reblog;
      }
      let contentWrapperElem = mastodonFeedCreateElement('div', 'contentWrapper' + (isReblog ? ' boosted' : ''));

      // add boosted post meta info
      if(isReblog) {
        let boostElem = mastodonFeedCreateElement('div', 'account');
        let boostAccountLink = mastodonFeedCreateElementAccountLink(showStatus.account);
        boostElem.appendChild(boostAccountLink);
        if(!options.content.hideStatusMeta && !options.content.hideDateTime) {
          boostElem.appendChild(mastodonFeedCreateElementTimeinfo(showStatus, options, showStatus.url));
        }

        contentWrapperElem.appendChild(boostElem);
      }

      let contentElem = mastodonFeedCreateElement('div', 'content');
      // Add lang attribute from status or fallback to reblog's language
      if (showStatus.language) {
        contentElem.setAttribute('lang', showStatus.language);
      } else if (showStatus.reblog && showStatus.reblog.language) {
        contentElem.setAttribute('lang', showStatus.reblog.language);
      }

      // handle content warnings
      if(showStatus.sensitive || showStatus.spoiler_text.length > 0) {
        let cwElem = mastodonFeedCreateElement('div', 'contentWarning');

        if(showStatus.spoiler_text.length > 0) {
          let cwTitleElem = mastodonFeedCreateElement('div', 'title');
          cwTitleElem.textContent = showStatus.spoiler_text;
          cwElem.appendChild(cwTitleElem);
        }

        let cwLinkElem = mastodonFeedCreateElement('a');
        cwLinkElem.href = '#';
        cwLinkElem.setAttribute('aria-label', 'Show content despite warning');
        cwLinkElem.onclick = function() {
          this.parentElement.style = 'display: none;';
          this.parentElement.nextSibling.style = 'display: block;';
          return false;
        }
        cwLinkElem.innerHTML = options.text.showContent;
        cwElem.appendChild(cwLinkElem);

        contentWrapperElem.appendChild(cwElem);
        contentElem.style = 'display: none;';
      }

      // add regular content
      let renderContent = showStatus.content;
      // inject emojis
      if(showStatus.emojis.length > 0) {
        showStatus.emojis.forEach(function(emoji) {
          renderContent = mastodonFeedInjectEmoji(renderContent, emoji);
        });
      }
      contentElem.insertAdjacentHTML('beforeend', mastodonFeedSanitizeHtml(renderContent));

      // handle media attachments
      if(showStatus.media_attachments.length > 0) {
        let mediaAttachmentsElem = mastodonFeedCreateElementMediaAttachments(showStatus, options);
        contentElem.appendChild(mediaAttachmentsElem);
      }

      // handle preview card
      if(options.showPreviewCards && showStatus.card != null) {
        let cardElem = mastodonFeedCreateElementPreviewCard(showStatus.card);
        contentElem.appendChild(cardElem);
      }

      contentWrapperElem.appendChild(contentElem);
      statusElem.appendChild(contentWrapperElem);
      rootElem.appendChild(statusElem);
    }
  }
  rootElem.querySelectorAll('a').forEach(function(e) {
    if('_self' != options.linkTarget) {
      e.target = options.linkTarget;
    }
  });
}

const mastodonFeedLoad = function(url, elementId, options) {
  const xhr = new XMLHttpRequest();
  xhr.open('GET', url, true);
  xhr.responseType = 'json';
  xhr.onload = function() {
    let statuses = xhr.response;
    const rootElem = document.getElementById(elementId);
    rootElem.innerHTML = '';
    if (window.includeMastodonFeedDebug) {
      console.log("IncludeMastodonFeedPlugin", 'url', url);
      console.log("IncludeMastodonFeedPlugin", 'elementId', elementId);
      console.log("IncludeMastodonFeedPlugin", 'options', options);
    }
    if (xhr.status === 200) {
      if (window.includeMastodonFeedDebug) {
        console.log("IncludeMastodonFeedPlugin", 'response', xhr.response);
      }
      if(options.excludeTags) {
        const filteredStatuses = [];
        const excludeTags = options.excludeTags.toLowerCase().split(',');
        for (const status of statuses) {
          if(status.tags && Array.isArray(status.tags)) {
            let excludeStatus = false;
            for (const tag of status.tags) {
              if(excludeTags.includes(tag.name)) {
                excludeStatus = true;
                break;
              }
            }
            if(!excludeStatus) {
              filteredStatuses.push(status);
            }
          }
        }
        statuses = filteredStatuses;
      }
      if(options.excludeConversationStarters && statuses.length > 0) {
        const filteredStatuses = [];
        for(let i = 0; i < statuses.length; i++) {
          let includeStatus = true;
          if(statuses[i].mentions.length > 0) {
            // parsed into an inert document: nothing in it loads or runs
            const statusContent = new DOMParser().parseFromString(statuses[i].content, 'text/html').body;
            const mentionUsername = statuses[i].mentions[0].acct.split('@')[0];
            const plainTextContent = statusContent.textContent || statusContent.innerText;
            if(plainTextContent.substring(1, ('@' + mentionUsername).length) == mentionUsername) {
              includeStatus = false;
            }
          }
          if(includeStatus) {
            filteredStatuses.push(statuses[i]);
          }
        }
        mastodonFeedRenderStatuses(filteredStatuses, rootElem, options);
      }
      else  {
        mastodonFeedRenderStatuses(statuses, rootElem, options);
      }
    }
    else {
      if (window.includeMastodonFeedDebug) {
        console.log("IncludeMastodonFeedPlugin", 'response error', xhr);
      }
      rootElem.appendChild(document.createTextNode(xhr.response.error));
    }
  };
  xhr.send();
}
