"""Strict test-only validator for the explicit OpenAPI schema subset used here.

Not a general OpenAPI validator. Unsupported schema keywords fail closed.
No dependencies, production API calls or data writes.
"""
import copy
import json
import pathlib
import re

PATH = pathlib.Path(__file__).resolve().parents[1] / 'contracts/provider-overview.openapi.json'
CONTRACT = json.loads(PATH.read_text(encoding='utf-8'))
RESOURCES = {'overview', 'regions', 'teams', 'region-detail', 'team-detail'}
assert CONTRACT['openapi'] == '3.0.3'
assert set(CONTRACT['paths']) == {'/api/v1/provider/' + name for name in RESOURCES}
assert CONTRACT['components']['securitySchemes']['bearerAuth'] == {'type':'http','scheme':'bearer'}

def require(condition, path, reason):
    if not condition:
        raise AssertionError(f'{path}: {reason}')

def check(value, schema, path='$'):
    allowed = {'type','required','properties','additionalProperties','items','maxItems',
               'pattern','minimum','maximum','nullable','enum','maxLength','description','default'}
    require(set(schema) <= allowed, path, 'unsupported schema keywords')
    kind = schema['type']
    require(kind in {'object','array','string','integer','boolean'}, path, 'unsupported type')
    if value is None and schema.get('nullable') is True:
        return
    if kind == 'object':
        require(type(value) is dict, path, 'object expected')
        props = schema['properties']
        required = schema.get('required', [])
        require(set(required) <= set(props), path, 'invalid required declaration')
        require(set(required) <= set(value), path, 'missing required property')
        require(schema.get('additionalProperties') is False, path, 'object must be closed')
        require(set(value) <= set(props), path, 'unexpected property')
        for key, item in value.items():
            check(item, props[key], path+'.'+key)
    elif kind == 'array':
        require(type(value) is list, path, 'array expected')
        require(len(value) <= schema.get('maxItems', len(value)), path, 'too many items')
        for i, item in enumerate(value):
            check(item, schema['items'], f'{path}[{i}]')
    elif kind == 'string':
        require(type(value) is str, path, 'string expected')
        if 'pattern' in schema:
            require(re.fullmatch(schema['pattern'], value) is not None, path, 'invalid string format')
        if 'maxLength' in schema:
            require(len(value) <= schema['maxLength'], path, 'string too long')
    elif kind == 'integer':
        require(type(value) is int, path, 'integer expected')
        require(schema.get('minimum', value) <= value <= schema.get('maximum', value), path, 'integer out of range')
    else:
        require(type(value) is bool, path, 'boolean expected')
    if 'enum' in schema:
        require(value in schema['enum'], path, 'unexpected enum value')

def response_schema(path, status):
    op = CONTRACT['paths']['/api/v1/'+path.split('?')[0]]['get']
    require(op['security'] == [{'bearerAuth':[]}], path, 'bearer security required')
    return op['responses'][str(status)]

def validate_response(path, status, body, cache_control):
    spec = response_schema(path, status)
    check(cache_control, spec['headers']['Cache-Control']['schema'], '$.header.Cache-Control')
    check(body, spec['content']['application/json']['schema'])
    if status != 200:
        return
    data = body['data']
    if 'items' in data:
        require(data['limit'] == data['page_size'], path, 'limit/page_size mismatch')
        require(len(data['items']) <= data['page_size'], path, 'page overflow')
        require(len(data['items']) == min(data['page_size'],max(0,data['total']-(data['page']-1)*data['page_size'])), path, 'page count mismatch')
        rows = data['items']
    elif 'record' in data:
        require(not data['truncated'] or len(data['children']) == 100, path, 'truncated children mismatch')
        rows = [data['record']] + data['children']
    else:
        rows = []
    ids = [row['id'] for row in rows]
    require(len(ids) == len(set(ids)), path, 'duplicate IDs')
    require(all(1 <= int(rid) <= 18446744073709551615 for rid in ids), path, 'unsigned BIGINT out of range')

def self_test():
    # Mutation tests prove that schema checks actually reject leaks and wrong types.
    path = 'provider/teams'
    good = {'data':{'items':[{'id':'1','name':'T','parent_name':None,'membership_count':'0'}],
                    'limit':1,'page':1,'page_size':1,'total':1}}
    validate_response(path, 200, good, 'no-store')
    bad = []
    for key, value in [('id',1),('id','18446744073709551616'),('membership_count',0),
                       ('membership_count','-1'),('parent_name',False),('user_id','123')]:
        item = copy.deepcopy(good);item['data']['items'][0][key]=value;bad.append(item)
    item=copy.deepcopy(good);del item['data']['items'][0]['name'];bad.append(item)
    item=copy.deepcopy(good);item['data']['page']=True;bad.append(item)
    item=copy.deepcopy(good);item['data']['total']=0;bad.append(item)
    for item in bad:
        try:
            validate_response(path,200,item,'no-store')
        except AssertionError:
            pass
        else:
            raise AssertionError('mutation accepted')
    for body, header in [({'code':'FORBIDDEN','message':'FORBIDDEN','data':{}},'no-store'),
                         ({'code':'NOT_FOUND','message':'NOT_FOUND'},'no-store'),
                         ({'code':'FORBIDDEN','message':'FORBIDDEN'},'public')]:
        try:
            validate_response(path,403,body,header)
        except AssertionError:
            pass
        else:
            raise AssertionError('error mutation accepted')
    print(f'Provider contract validator: {len(bad)+3} negative mutations rejected')
