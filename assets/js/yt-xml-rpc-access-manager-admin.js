/**
 * YT XML-RPC Access Manager Admin JavaScript
 *
 * @format
 * @package YT_XML_RPC_Access_Manager
 * @version 1.0.0
 */

(function ($) {
	"use strict";

	/**
	 * Main plugin object
	 */
	const XRAM = {
		/**
		 * Initialize the plugin
		 */
		init: function () {
			this.tabSwitching();
			this.clearLogs();
			this.exportLogs();
			this.refreshLogs();
		},

		/**
		 * Handle tab switching
		 */
		tabSwitching: function () {
			$(".xram-tab-button").on("click", function (e) {
				e.preventDefault();

				const targetTab = $(this).data("tab");

				// Update button states
				$(".xram-tab-button").removeClass("active");
				$(this).addClass("active");

				// Update content visibility
				$(".xram-tab-content").removeClass("active");
				$("#xram-tab-" + targetTab).addClass("active");

				// Store active tab in session storage
				try {
					sessionStorage.setItem("xram_active_tab", targetTab);
				} catch (e) {
					// Silently fail if sessionStorage is not available
				}
			});

			// Restore active tab from session storage
			try {
				const activeTab = sessionStorage.getItem("xram_active_tab");
				if (activeTab) {
					$('.xram-tab-button[data-tab="' + activeTab + '"]').trigger("click");
				}
			} catch (e) {
				// Silently fail if sessionStorage is not available
			}
		},

		/**
		 * Clear logs functionality
		 */
		clearLogs: function () {
			$("#xram-clear-logs").on("click", function (e) {
				e.preventDefault();

				if (!confirm("Are you sure you want to clear all logs? This action cannot be undone.")) {
					return;
				}

				const $button = $(this);
				const originalText = $button.text();

				// Disable button and show loading state
				$button.prop("disabled", true).text("Clearing...");

				$.ajax({
					url: xramData.ajaxUrl,
					type: "POST",
					data: {
						action: "xram_clear_logs",
						nonce: xramData.nonce
					},
					success: function (response) {
						if (response.success) {
							XRAM.showNotice("success", response.data.message);

							// Reload the page to show empty logs
							setTimeout(function () {
								location.reload();
							}, 1000);
						} else {
							XRAM.showNotice("error", response.data.message);
						}
					},
					error: function (xhr, status, error) {
						XRAM.showNotice("error", "An error occurred while clearing logs: " + error);
					},
					complete: function () {
						$button.prop("disabled", false).text(originalText);
					}
				});
			});
		},

		/**
		 * Export logs functionality
		 */
		exportLogs: function () {
			$("#xram-export-logs").on("click", function (e) {
				e.preventDefault();

				const $button = $(this);
				const originalText = $button.text();

				// Disable button and show loading state
				$button.prop("disabled", true).text("Exporting...");

				$.ajax({
					url: xramData.ajaxUrl,
					type: "POST",
					data: {
						action: "xram_export_logs",
						nonce: xramData.nonce
					},
					success: function (response) {
						if (response.success) {
							// Create download link
							const blob = new Blob([response.data.csv], { type: "text/csv;charset=utf-8;" });
							const link = document.createElement("a");
							const url = URL.createObjectURL(blob);
							const timestamp = new Date().toISOString().replace(/[:.]/g, "-").substring(0, 19);

							link.setAttribute("href", url);
							link.setAttribute("download", "xram-logs-" + timestamp + ".csv");
							link.style.visibility = "hidden";

							document.body.appendChild(link);
							link.click();
							document.body.removeChild(link);

							XRAM.showNotice("success", "Logs exported successfully!");
						} else {
							XRAM.showNotice("error", response.data.message);
						}
					},
					error: function (xhr, status, error) {
						XRAM.showNotice("error", "An error occurred while exporting logs: " + error);
					},
					complete: function () {
						$button.prop("disabled", false).text(originalText);
					}
				});
			});
		},

		/**
		 * Refresh logs functionality
		 */
		refreshLogs: function () {
			$("#xram-refresh-logs").on("click", function (e) {
				e.preventDefault();
				location.reload();
			});
		},

		/**
		 * Show admin notice
		 *
		 * @param {string} type - Notice type (success, error, warning, info)
		 * @param {string} message - Notice message
		 */
		showNotice: function (type, message) {
			const noticeClass = "notice notice-" + type + " is-dismissible";
			const notice = $("<div>", {
				class: noticeClass,
				html: "<p>" + message + "</p>"
			});

			// Remove existing notices
			$(".notice").remove();

			// Add new notice
			$(".xram-settings-wrap h1").after(notice);

			// Scroll to notice
			$("html, body").animate(
				{
					scrollTop: notice.offset().top - 50
				},
				300
			);

			// Initialize WordPress dismiss functionality
			if (typeof wp !== "undefined" && wp.notices) {
				wp.notices.init();
			}

			// Auto-dismiss after 5 seconds
			setTimeout(function () {
				notice.fadeOut(300, function () {
					$(this).remove();
				});
			}, 5000);
		},

		/**
		 * Add loading state to element
		 *
		 * @param {jQuery} $element - Element to add loading state to
		 */
		addLoadingState: function ($element) {
			$element.addClass("xram-loading");
		},

		/**
		 * Remove loading state from element
		 *
		 * @param {jQuery} $element - Element to remove loading state from
		 */
		removeLoadingState: function ($element) {
			$element.removeClass("xram-loading");
		}
	};

	/**
	 * Initialize on document ready
	 */
	$(document).ready(function () {
		XRAM.init();
	});

	/**
	 * Handle form submission confirmation for critical changes
	 */
	$(document).on("submit", "#xram-tab-settings form", function () {
		const disableXMLRPC = $('input[name="yt_xml_rpc_access_manager_options[disable_xmlrpc]"]').is(":checked");
		const disableREST = $('input[name="yt_xml_rpc_access_manager_options[disable_rest_api]"]').is(":checked");

		if (disableXMLRPC || disableREST) {
			const message =
				"You are about to disable important API functionality. This may affect plugins and integrations. Are you sure you want to continue?";
			return confirm(message);
		}

		return true;
	});

	/**
	 * Add visual feedback for checkbox changes
	 */
	$(document).on("change", 'input[type="checkbox"]', function () {
		const $label = $(this).closest("label");

		if ($(this).is(":checked")) {
			$label.css("font-weight", "600");
		} else {
			$label.css("font-weight", "normal");
		}
	});

	/**
	 * Initialize checkbox states on load
	 */
	$(document).ready(function () {
		$('input[type="checkbox"]:checked').each(function () {
			$(this).closest("label").css("font-weight", "600");
		});
	});

	/**
	 * Add data labels for responsive table (mobile view)
	 */
	$(document).ready(function () {
		$(".xram-logs-table tbody tr").each(function () {
			$(this)
				.find("td")
				.each(function (index) {
					const headerText = $(".xram-logs-table thead th").eq(index).text();
					$(this).attr("data-label", headerText);
				});
		});
	});

	/**
	 * Keyboard navigation for tabs
	 */
	$(document).on("keydown", ".xram-tab-button", function (e) {
		const $tabs = $(".xram-tab-button");
		const currentIndex = $tabs.index(this);

		if (e.keyCode === 37) {
			// Left arrow
			e.preventDefault();
			const prevIndex = currentIndex === 0 ? $tabs.length - 1 : currentIndex - 1;
			$tabs.eq(prevIndex).focus().trigger("click");
		} else if (e.keyCode === 39) {
			// Right arrow
			e.preventDefault();
			const nextIndex = currentIndex === $tabs.length - 1 ? 0 : currentIndex + 1;
			$tabs.eq(nextIndex).focus().trigger("click");
		}
	});
})(jQuery);
