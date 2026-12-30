/*
 * Kiểm tra thiết kế ở khổ hẹp: mở bản xem trước trong khung ẩn rộng 360px (điện thoại) và 768px (máy tính bảng),
 * tìm chữ đè lên nhau, phần tràn ra ngoài và chữ bị cắt. Dùng: SMCCheck.run(url) → Promise([{ width, type, quote, html }]).
 */
(function () {
	'use strict';
	var WIDTHS = [360, 768], MAX = 6;

	function clean(el) { return el.outerHTML.replace(/\s+/g, ' ').slice(0, 1800); }
	function quote(el) { return (el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 200); }

	/** Khung cuộn ngang hoặc cắt phần thừa chứa phần tử: phần nằm ngoài khung đó không hiện ra nên không tính. */
	function clipper(el, root, win) {
		for (var p = el.parentElement; p && p !== root.parentElement; p = p.parentElement) {
			if (win.getComputedStyle(p).overflowX !== 'visible') return p;
		}
		return null;
	}
	function hidden(el, root, win) {
		for (var p = el; p && p !== root.parentElement; p = p.parentElement) {
			var s = win.getComputedStyle(p);
			if (s.display === 'none' || s.visibility === 'hidden' || +s.opacity === 0 || s.clipPath === 'inset(50%)') return true;
			// Câu trả lời của mục hỏi đáp đang đóng: không hiện ra nhưng vẫn có toạ độ.
			if (p.tagName === 'DETAILS' && !p.open && !(el.closest('summary') && el.closest('summary').parentElement === p) && p !== el) return true;
			// Chữ chỉ dành cho trình đọc màn hình.
			if (s.position === 'absolute' && p.offsetWidth <= 1 && p.offsetHeight <= 1) return true;
		}
		return false;
	}

	function inspect(doc, win, width) {
		var root = doc.querySelector('.smc-root'), out = [], seen = [];
		if (!root) return out;
		var box = root.getBoundingClientRect();
		function add(type, el) {
			if (out.length >= MAX || seen.some(function (x) { return x === el || x.contains(el) || el.contains(x); })) return;
			seen.push(el);
			out.push({ width: width, type: type, quote: quote(el), html: clean(el) });
		}

		// 1. Tràn ngang và chữ bị cắt.
		Array.prototype.forEach.call(root.querySelectorAll('*'), function (el) {
			if (el.closest('svg') && el.tagName.toLowerCase() !== 'svg') return;
			var r = el.getBoundingClientRect();
			if (r.width < 2 || r.height < 2) return;
			if ((r.right > box.right + 3 || r.left < box.left - 3) && !clipper(el, root, win) && !hidden(el, root, win)) add('overflow', el);
			var s = win.getComputedStyle(el);
			if (s.overflowX === 'hidden' && el.scrollWidth > el.clientWidth + 3 && !el.querySelector('img, video, [data-smc-track]') && !el.closest('[data-smc-track]') && el.textContent.trim() && !hidden(el, root, win)) add('cut', el);
		});

		// 2. Chữ đè lên chữ: so khung của từng dòng chữ thuộc các phần tử khác nhau.
		var lines = [], walk = doc.createTreeWalker(root, 4), node, range = doc.createRange();
		while ((node = walk.nextNode()) && lines.length < 1500) {
			if (!node.nodeValue.trim() || hidden(node.parentElement, root, win)) continue;
			var clip = clipper(node.parentElement, root, win), c = clip ? clip.getBoundingClientRect() : null;
			range.selectNodeContents(node);
			Array.prototype.forEach.call(range.getClientRects(), function (r) {
				// Bớt phần trống trên dưới của dòng, để hai dòng sát nhau không bị tính là đè.
				var t = { el: node.parentElement, l: r.left, r: r.right, t: r.top + r.height * 0.22, b: r.bottom - r.height * 0.22 };
				if (c) { t.l = Math.max(t.l, c.left); t.r = Math.min(t.r, c.right); t.t = Math.max(t.t, c.top); t.b = Math.min(t.b, c.bottom); }
				if (t.r - t.l > 2 && t.b - t.t > 2) lines.push(t);
			});
		}
		lines.sort(function (a, b) { return a.t - b.t; });
		for (var i = 0; i < lines.length; i++) {
			for (var j = i + 1; j < lines.length && lines[j].t < lines[i].b; j++) {
				var a = lines[i], b = lines[j];
				if (a.el === b.el) continue;
				var w = Math.min(a.r, b.r) - Math.max(a.l, b.l), h = Math.min(a.b, b.b) - Math.max(a.t, b.t);
				if (w > 3 && h > 2) {
					var p = a.el;
					while (p && !p.contains(b.el)) p = p.parentElement;
					add('overlap', p === root ? b.el : p);
				}
			}
		}
		return out;
	}

	function at(url, width) {
		return new Promise(function (resolve) {
			var f = document.createElement('iframe'), done = false;
			f.setAttribute('aria-hidden', 'true');
			f.tabIndex = -1;
			f.style.cssText = 'position:absolute;left:-9999px;top:0;height:900px;border:0;width:' + width + 'px';
			function finish(list) { if (!done) { done = true; f.remove(); resolve(list); } }
			setTimeout(function () { finish([]); }, 20000);
			f.onload = function () {
				try {
					var doc = f.contentDocument, st = doc.createElement('style');
					// Hiện sẵn các phần chờ cuộn tới mới hiện; tắt chuyển động để đo đúng vị trí cuối.
					st.textContent = '.smc-root [data-smc-reveal]{opacity:1!important;transform:none!important}.smc-root *{transition:none!important;animation:none!important}';
					doc.head.appendChild(st);
					// Mở sẵn các mục hỏi đáp để kiểm tra cả câu trả lời.
					Array.prototype.forEach.call(doc.querySelectorAll('.smc-root details'), function (d) { d.open = true; });
					(doc.fonts ? doc.fonts.ready : Promise.resolve()).then(function () {
						setTimeout(function () { try { finish(inspect(doc, f.contentWindow, width)); } catch (e) { finish([]); } }, 500);
					});
				} catch (e) { finish([]); }
			};
			f.src = url;
			document.body.appendChild(f);
		});
	}

	var NOTE = {
		overlap: 'Text overlaps other text here.',
		overflow: 'This part is wider than the screen and sticks out sideways.',
		cut: 'Text is cut off here.'
	};

	window.SCSEOCheck = {
		inspect: inspect,
		run: function (url) {
			return WIDTHS.reduce(function (p, w) {
				return p.then(function (all) {
					return at(url, w).then(function (list) {
						// Cùng một chỗ lỗi ở cả hai khổ thì chỉ báo một lần.
						return all.concat(list.filter(function (x) { return !all.some(function (y) { return y.html === x.html; }); }));
					});
				});
			}, Promise.resolve([])).then(function (all) { return all.slice(0, MAX); });
		},
		/** Góp ý gửi cho AI để sửa các lỗi tìm được. Viết bằng tiếng Anh vì là chỉ dẫn kỹ thuật, không hiện cho người dùng. */
		comments: function (issues) {
			return issues.map(function (x) {
				return { note: 'Layout bug on a ' + x.width + 'px wide screen: ' + NOTE[x.type] + ' Fix it with CSS for narrow widths (let items wrap or stack, remove nowrap or fixed widths). Do not change the wording, the order or the look on desktop.', quote: x.quote, html: x.html };
			});
		}
	};
})();
