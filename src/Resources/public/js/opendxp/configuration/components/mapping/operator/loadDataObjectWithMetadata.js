/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 */

/**
 * «Загрузить объект с метаданными»: колонки источника — [ключ объекта, значения колонок
 * метаданных по порядку]. Загрузка объекта — как у loadDataObject, сверху — список колонок
 * advanced-связи и флаг «пустые значения снимают связь».
 */
opendxp.registerNS("opendxp.plugin.opendxpDataImporterBundle.configuration.components.mapping.operator.loadDataObjectWithMetadata");
opendxp.plugin.opendxpDataImporterBundle.configuration.components.mapping.operator.loadDataObjectWithMetadata = Class.create(opendxp.plugin.opendxpDataImporterBundle.configuration.components.mapping.operator.loadDataObject, {

    type: 'loadDataObjectWithMetadata',

    getFormItems: function($super) {
        const items = $super();
        const settings = this.data.settings || {};
        const columns = Array.isArray(settings.metadataColumns) ? settings.metadataColumns.join(',') : (settings.metadataColumns || '');

        items.push(
            Ext.create('Ext.form.field.Text', {
                fieldLabel: t('plugin_opendxp_datahub_data_importer_configpanel_transformation_pipeline_metadata_columns'),
                name: 'settings.metadataColumns',
                value: columns,
                width: 400,
                allowBlank: false,
                msgTarget: 'under',
                listeners: {
                    change: this.inputChangePreviewUpdate.bind(this)
                }
            }),
            Ext.create('Ext.form.field.Checkbox', {
                fieldLabel: t('plugin_opendxp_datahub_data_importer_configpanel_transformation_pipeline_remove_if_metadata_empty'),
                name: 'settings.removeIfMetadataEmpty',
                value: settings.removeIfMetadataEmpty || false,
                inputValue: true,
                uncheckedValue: false,
                listeners: {
                    change: this.inputChangePreviewUpdate.bind(this)
                }
            })
        );

        return items;
    }

});
