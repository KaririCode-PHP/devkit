#!/usr/bin/env python3
"""Validate JSON documents against a JSON Schema file.

Usage: python3 tests/json-schema-check.py <schema.json> <document.json> [<document.json> ...]

Needs the `jsonschema` package (version 4.18 or newer). A `$ref` to another schema is read from
the directory of the schema file, by file name or by the `$id` the sibling declares; nothing is
fetched from the network. Exit status: 0 when every document is valid, 1 when one is not, 2 on a
usage or input error.
"""

import json
import pathlib
import sys

import jsonschema
from referencing import Registry, Resource
from referencing.exceptions import NoSuchResource


def main(arguments: list[str]) -> int:
    if len(arguments) < 2:
        print(__doc__, file=sys.stderr)
        return 2
    schema_path = pathlib.Path(arguments[0]).resolve()
    schema = json.loads(schema_path.read_text(encoding="utf-8"))
    validator_class = jsonschema.validators.validator_for(schema)
    validator_class.check_schema(schema)

    def retrieve(uri: str) -> Resource:
        # A schema that declares an `$id` refers to its siblings below that identifier, not below the file.
        sibling = schema_path.parent / uri.rsplit("/", 1)[-1]
        if not sibling.is_file():
            raise NoSuchResource(ref=uri)
        contents = json.loads(sibling.read_text(encoding="utf-8"))
        if uri != sibling.as_uri() and contents.get("$id") != uri:
            raise NoSuchResource(ref=uri)
        return Resource.from_contents(contents)

    resource = Resource.from_contents(schema)
    registry = Registry(retrieve=retrieve).with_resource(schema_path.as_uri(), resource)
    validator = validator_class({"$ref": schema_path.as_uri()}, registry=registry)
    status = 0
    for name in arguments[1:]:
        document = json.loads(pathlib.Path(name).read_text(encoding="utf-8"))
        errors = sorted(validator.iter_errors(document), key=lambda error: list(error.absolute_path))
        for error in errors[:20]:
            print(f"{name}: at /{'/'.join(str(part) for part in error.absolute_path)}: {error.message[:200]}")
        print(f"{name}: {'valid' if not errors else 'INVALID'} against {schema_path.name}")
        status = status or (1 if errors else 0)
    return status


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
